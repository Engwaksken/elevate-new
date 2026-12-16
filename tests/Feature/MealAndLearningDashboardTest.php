<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\Indicator;
use App\Models\IndicatorResult;
use App\Models\IndicatorTarget;
use App\Models\Permission;
use App\Models\Programme;
use App\Models\Project;
use App\Models\Result;
use App\Models\ResultsFramework;
use App\Models\Role;
use App\Models\User;
use App\Services\Meal\LearningDashboardService;
use App\Services\Meal\MealDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MealAndLearningDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function staffWith(array $permissions): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        $role = Role::firstOrCreate(['slug' => 'dashboard-tester-'.md5(implode(',', $permissions))], ['name' => 'Dashboard Tester']);
        $role->permissions()->sync(collect($permissions)->map(fn ($slug) => Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'module' => explode('.', $slug)[0]]
        )->id)->all());
        $user->roles()->attach($role);

        return $user;
    }

    /**
     * One course with five learners: three still learning, one completed,
     * one withdrawn. Four sessions held. Learner A attends all four,
     * B attends two (one late), C attends none.
     *
     * @return array{course: Course, cohort: Cohort, learners: array<string, User>}
     */
    private function learningData(): array
    {
        $programme = Programme::create(['name' => 'Digital Skills', 'status' => 'active']);
        $project = Project::create(['programme_id' => $programme->id, 'name' => 'Coding Bootcamp', 'status' => 'active']);
        $cohort = Cohort::create(['programme_id' => $programme->id, 'name' => 'Cohort 1', 'status' => 'active']);
        $course = Course::create(['programme_id' => $programme->id, 'project_id' => $project->id, 'title' => 'Web Basics', 'status' => 'published']);

        $learners = [];
        foreach (['A' => 'in_progress', 'B' => 'in_progress', 'C' => 'enrolled', 'D' => 'completed', 'E' => 'withdrawn'] as $key => $status) {
            $learners[$key] = User::factory()->create(['name' => 'Learner '.$key, 'user_type' => 'participant']);
            Enrolment::create(['course_id' => $course->id, 'user_id' => $learners[$key]->id, 'cohort_id' => $cohort->id, 'status' => $status, 'enrolled_at' => now()->subWeeks(3)]);
        }

        $sessions = collect(range(1, 4))->map(fn ($i) => AttendanceSession::create([
            'course_id' => $course->id, 'title' => 'Session '.$i, 'session_date' => now()->subDays(20 - $i)->toDateString(),
        ]));

        foreach ($sessions as $i => $session) {
            AttendanceRecord::create(['attendance_session_id' => $session->id, 'user_id' => $learners['A']->id, 'status' => 'present']);
            AttendanceRecord::create(['attendance_session_id' => $session->id, 'user_id' => $learners['B']->id, 'status' => match ($i) { 0 => 'present', 1 => 'late', default => 'absent' }]);
        }

        return compact('course', 'cohort', 'learners');
    }

    public function test_attendance_and_dropouts_are_measured_against_enrolment(): void
    {
        $this->learningData();

        $data = app(LearningDashboardService::class)->build([]);
        $s = $data['summary'];

        $this->assertSame(5, $s['enrolled']);
        $this->assertSame(3, $s['active']);
        $this->assertSame(1, $s['dropped']);
        $this->assertSame(20.0, $s['dropout_rate']);
        $this->assertSame(20.0, $s['completion_rate']);
        $this->assertSame(4, $s['sessions']);
        // 4 sessions x 3 learners still enrolled = 12 expected; A 4 + B 2 = 6 attended.
        $this->assertSame(12, $s['expected']);
        $this->assertSame(6, $s['attended']);
        $this->assertSame(50.0, $s['attendance_rate']);

        $this->assertSame('Web Basics', $data['courses'][0]['name']);
        $this->assertSame(50.0, $data['cohorts'][0]['attendance_rate']);
        $this->assertSame(20.0, $data['cohorts'][0]['dropout_rate']);

        // B (50%) is not below half; C (0%) is.
        $this->assertSame(['Learner C'], $data['at_risk']->pluck('name')->all());
    }

    public function test_learning_dashboard_page_filters_and_exports(): void
    {
        ['course' => $course] = $this->learningData();
        $other = Course::create(['title' => 'Other Course', 'status' => 'published']);
        Enrolment::create(['course_id' => $other->id, 'user_id' => User::factory()->create()->id, 'status' => 'withdrawn']);

        $staff = $this->staffWith(['courses.view']);

        $this->actingAs($staff)->get(route('admin.learning.dashboard'))
            ->assertOk()->assertSee('Learning Dashboard')->assertSee('Attendance rate')->assertSee('Other Course');

        $this->actingAs($staff)->get(route('admin.learning.dashboard', ['course_id' => $course->id]))
            ->assertOk()->assertSee('Web Basics')->assertDontSee('Other Course</strong>', false);

        $csv = $this->actingAs($staff)->get(route('admin.learning.dashboard', ['export' => 'csv', 'list' => 'at-risk']))->streamedContent();
        $this->assertStringContainsString('Learner C', $csv);
    }

    public function test_learning_dashboard_requires_a_learning_permission(): void
    {
        $this->actingAs($this->staffWith(['hr.view']))->get(route('admin.learning.dashboard'))->assertForbidden();
    }

    public function test_meal_dashboard_shows_every_section_and_indicator_progress(): void
    {
        $this->learningData();
        $programme = Programme::first();

        $framework = ResultsFramework::create(['programme_id' => $programme->id, 'title' => 'Economic Empowerment Framework']);
        $impact = Result::create(['results_framework_id' => $framework->id, 'result_level' => 'impact', 'title' => 'Women earn more']);
        $outcome = Result::create(['results_framework_id' => $framework->id, 'parent_id' => $impact->id, 'result_level' => 'outcome', 'title' => 'Graduates find work']);

        $indicator = Indicator::create(['programme_id' => $programme->id, 'result_id' => $outcome->id, 'name' => 'Graduates employed', 'result_level' => 'outcome', 'status' => 'active']);
        IndicatorTarget::create(['indicator_id' => $indicator->id, 'period_type' => 'annual', 'period_label' => '2026', 'target_numeric' => 200]);
        IndicatorResult::create(['indicator_id' => $indicator->id, 'reporting_period' => 'Q3 2026', 'actual_numeric' => 150, 'verification_status' => 'verified', 'verified_at' => now()]);
        IndicatorResult::create(['indicator_id' => $indicator->id, 'reporting_period' => 'Q4 2026', 'actual_numeric' => 999, 'verification_status' => 'submitted']);

        $progress = app(MealDashboardService::class)->indicatorProgress()->firstWhere('id', $indicator->id);
        $this->assertSame(75.0, $progress['percent'], 'Only verified results count.');

        $tree = app(MealDashboardService::class)->resultsTree();
        $this->assertSame('Women earn more', $tree[0]['results'][0]['title']);
        $this->assertSame('Graduates find work', $tree[0]['results'][0]['children'][0]['title']);
        $this->assertSame('Graduates employed', $tree[0]['results'][0]['children'][0]['indicators'][0]['name']);

        $programmeRow = app(MealDashboardService::class)->programmes()->first();
        $this->assertSame(5, $programmeRow['enrolled']);
        $this->assertSame(1, $programmeRow['dropped']);

        $response = $this->actingAs($this->staffWith(['meal.view']))->get(route('admin.meal.dashboard'));
        $response->assertOk();
        foreach (['Overall Impact', 'Programs', 'Projects', 'Reports', 'Surveys', 'Main Frameworks', 'Results Framework',
            'Digital Skills', 'Coding Bootcamp', 'Economic Empowerment Framework', 'Graduates find work', '75% achieved'] as $text) {
            $response->assertSee($text);
        }

        $this->actingAs($this->staffWith(['meal.view']))->get(route('admin.meal.dashboard', ['framework' => $framework->id]))->assertOk();
    }

    public function test_meal_dashboard_renders_with_no_data(): void
    {
        $this->actingAs($this->staffWith(['meal.view']))->get(route('admin.meal.dashboard'))
            ->assertOk()->assertSee('No programmes yet.')->assertSee('No results framework yet.');
    }

    public function test_sidebar_separates_programmes_and_learning(): void
    {
        $html = $this->actingAs($this->staffWith(['programmes.manage', 'courses.view', 'meal.view']))->get(route('admin.learning.dashboard'))->getContent();

        // The other dashboards are tabs of this one.
        $this->assertStringContainsString('My dashboard', $html);
        $this->assertStringContainsString(route('admin.meal.dashboard'), $html);
        $this->assertStringNotContainsString('Programmes &amp; Learning', $html);
    }
}
