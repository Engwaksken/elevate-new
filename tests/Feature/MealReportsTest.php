<?php

namespace Tests\Feature;

use App\Models\CourseApplication;
use App\Models\CourseCall;
use App\Models\Enrolment;
use App\Models\Course;
use App\Models\MealReport;
use App\Models\ParticipantOutcome;
use App\Models\Permission;
use App\Models\Profile;
use App\Models\Programme;
use App\Models\Role;
use App\Models\SuccessStory;
use App\Models\User;
use App\Services\Meal\MealReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MealReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2026-12-14 09:00:00');

        if (! Schema::hasTable('personal_access_tokens')) {
            (include base_path('vendor/laravel/sanctum/database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
        }
    }

    private function staffWith(array $permissions = []): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($permissions) {
            $role = Role::firstOrCreate(['slug' => 'meal-tester-'.md5(implode(',', $permissions))], ['name' => 'MEAL Tester '.implode(',', $permissions)]);
            $role->permissions()->sync(collect($permissions)->map(fn ($slug) => Permission::firstOrCreate(
                ['slug' => $slug], ['name' => $slug, 'module' => explode('.', $slug)[0]]
            )->id)->all());
            $user->roles()->attach($role);
        }

        return $user;
    }

    private function participant(string $gender, string $district = 'Kampala'): User
    {
        $user = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        Profile::create(['user_id' => $user->id, 'gender' => $gender, 'district' => $district, 'date_of_birth' => '2004-05-01']);

        return $user;
    }

    /** One call (10 slots) in November: 4 applications, 2 approved, 1 enrolled. */
    private function courseCall(): CourseCall
    {
        $call = CourseCall::create(['title' => 'Digital Skills Intake', 'status' => 'closed', 'available_slots' => 10,
            'opens_at' => '2026-11-01 00:00:00', 'closes_at' => '2026-11-20 23:59:59']);
        foreach ([['female', 'approved', true], ['female', 'approved', false], ['male', 'rejected', false], ['female', 'shortlisted', false]] as [$gender, $status, $enrolled]) {
            CourseApplication::create(['course_call_id' => $call->id, 'user_id' => $this->participant($gender)->id, 'status' => $status,
                'submitted_at' => '2026-11-05 10:00:00', 'enrolled_at' => $enrolled ? '2026-11-25 10:00:00' : null]);
        }

        return $call;
    }

    private function section(MealReport $report, string $key): array
    {
        return collect($report->data['sections'])->firstWhere('key', $key);
    }

    public function test_monthly_report_is_generated_with_every_section(): void
    {
        $this->courseCall();
        $course = Course::create(['title' => 'Web Basics', 'status' => 'published']);
        Enrolment::create(['course_id' => $course->id, 'user_id' => $this->participant('female', 'Gulu')->id, 'status' => 'in_progress', 'enrolled_at' => '2026-11-10 10:00:00']);
        ParticipantOutcome::create(['user_id' => User::where('user_type', 'participant')->first()->id, 'outcome_type' => 'new_wage_employment',
            'outcome_date' => '2026-11-15', 'income_amount' => 500000, 'income_currency' => 'UGX', 'verification_status' => 'verified']);

        $staff = $this->staffWith(['meal.view']);
        $this->actingAs($staff)->post(route('admin.meal.reports.store'), ['type' => 'monthly', 'period_date' => '2026-11-01'])
            ->assertRedirect();

        $report = MealReport::sole();
        $this->assertSame('Monthly report – November 2026', $report->title);
        $this->assertSame('2026-11-30', $report->period_end->toDateString());
        $this->assertSame(
            ['headline', 'reach', 'learning', 'course_calls', 'outcomes', 'indicators', 'programmes', 'engagement', 'surveys', 'stories'],
            collect($report->data['sections'])->pluck('key')->all()
        );

        $calls = $this->section($report, 'course_calls');
        // Call, status, open, slots, applications, shortlisted, approved, waitlisted, rejected, enrolled, fill rate, conversion.
        $this->assertSame(['Digital Skills Intake', 'Closed'], array_slice($calls['rows'][0], 0, 2));
        $this->assertSame([10, 4, 1, 2, 0, 1, 1, '20%', '25%'], array_slice($calls['rows'][0], 3));

        $reach = $this->section($report, 'reach');
        $this->assertContains(['Gender', 'Female', 1, '100%'], $reach['rows']);
        $this->assertContains(['District (top 10)', 'Gulu', 1, '100%'], $reach['rows']);

        $this->assertSame([['New wage employment', 1, 'UGX 500,000']], $this->section($report, 'outcomes')['rows']);

        $this->actingAs($staff)->get(route('admin.meal.reports.show', $report))
            ->assertOk()->assertSee('Digital Skills Intake')->assertSee('Reach and disaggregation')->assertSee('Save narrative');

        $pdf = $this->actingAs($staff)->get(route('admin.meal.reports.pdf', $report));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_course_call_report_for_one_call_shows_who_applied(): void
    {
        $call = $this->courseCall();
        $service = app(MealReportService::class);
        [$start, $end, $label] = $service->period('course_call', null, '2026-01-01', '2026-12-31');
        $report = $service->generate('course_call', $start, $end, $label, ['course_call_id' => $call->id]);

        $this->assertStringContainsString('Digital Skills Intake', $report->title);
        $who = $this->section($report, 'course_call_detail');
        $this->assertContains(['Gender', 'Female', 3, 2, '66.7%'], $who['rows']);
        $this->assertContains(['Gender', 'Male', 1, 0, '0%'], $who['rows']);
    }

    public function test_narrative_approval_and_permissions(): void
    {
        $viewer = $this->staffWith(['meal.view']);
        $manager = $this->staffWith(['meal.manage']);
        $plain = $this->staffWith();

        $this->actingAs($plain)->get(route('admin.meal.reports.index'))->assertForbidden();

        $this->actingAs($viewer)->post(route('admin.meal.reports.store'), ['type' => 'quarterly', 'period_date' => '2026-08-15']);
        $report = MealReport::sole();
        $this->assertSame('Q3 2026', $report->period_label);

        $this->actingAs($viewer)->put(route('admin.meal.reports.update', $report), ['narrative' => ['summary' => 'A strong quarter.']])->assertRedirect();
        $this->assertSame('A strong quarter.', $report->fresh()->narrative['summary']);

        $this->actingAs($viewer)->post(route('admin.meal.reports.approve', $report))->assertForbidden();
        $this->actingAs($manager)->post(route('admin.meal.reports.approve', $report))->assertRedirect();
        $this->assertTrue($report->fresh()->isApproved());

        // Approved reports are locked.
        $this->actingAs($viewer)->put(route('admin.meal.reports.update', $report), ['narrative' => ['summary' => 'Changed']])->assertStatus(422);
        $this->actingAs($viewer)->post(route('admin.meal.reports.regenerate', $report))->assertStatus(422);
        $this->assertDatabaseHas('user_notifications', ['user_id' => $viewer->id, 'title' => 'Report approved']);
    }

    public function test_due_reports_are_generated_once_and_staff_are_told(): void
    {
        $viewer = $this->staffWith(['meal.view']);

        $this->artisan('meal:generate-reports')->assertSuccessful();
        $this->assertEqualsCanonicalizing(
            ['Monthly report – November 2026', 'Quarterly report – Q3 2026', 'Annual report – 2025'],
            MealReport::pluck('title')->all()
        );
        $this->assertTrue(MealReport::where('auto_generated', true)->count() === 3);
        $this->assertSame(3, \DB::table('user_notifications')->where('user_id', $viewer->id)->count());

        $this->artisan('meal:generate-reports')->assertSuccessful();
        $this->assertSame(3, MealReport::count());
    }

    public function test_success_stories_need_consent_and_approval_to_reach_reports(): void
    {
        $fieldOfficer = $this->staffWith();
        $manager = $this->staffWith(['meal.manage']);
        $programme = Programme::create(['name' => 'Digital Skills', 'status' => 'active']);

        $this->actingAs($fieldOfficer)->post(route('admin.meal.stories.store'), [
            'title' => 'From unemployed to tailor', 'participant_name' => 'Amina N.', 'programme_id' => $programme->id,
            'change_achieved' => 'She now runs a tailoring shop employing two people.', 'story_date' => '2026-12-01',
            'consent_obtained' => '0',
        ])->assertRedirect();
        $story = SuccessStory::sole();
        $this->assertDatabaseHas('user_notifications', ['user_id' => $manager->id, 'title' => 'New success story to review']);

        // A field officer sees only their own stories and cannot review.
        $this->actingAs($fieldOfficer)->get(route('admin.meal.stories.index'))->assertOk()->assertSee('From unemployed to tailor');
        $this->actingAs($fieldOfficer)->post(route('admin.meal.stories.review', $story), ['decision' => 'approved'])->assertForbidden();

        // No consent: cannot be approved.
        $this->actingAs($manager)->post(route('admin.meal.stories.review', $story), ['decision' => 'approved'])->assertSessionHasErrors('decision');

        $this->actingAs($fieldOfficer)->put(route('admin.meal.stories.update', $story), [
            'title' => 'From unemployed to tailor', 'participant_name' => 'Amina N.', 'change_achieved' => $story->change_achieved,
            'consent_obtained' => '1', 'consent_date' => '2026-12-01', 'consent_scope' => 'donors', 'anonymise' => '1',
        ])->assertRedirect();
        $this->actingAs($manager)->post(route('admin.meal.stories.review', $story), ['decision' => 'approved'])->assertRedirect();
        $this->assertSame('approved', $story->fresh()->status);

        $service = app(MealReportService::class);
        [$start, $end, $label] = $service->period('monthly', '2026-12-01');
        $stories = $this->section($service->generate('monthly', $start, $end, $label), 'stories')['stories'];
        $this->assertCount(1, $stories);
        $this->assertSame('Participant (name withheld)', $stories[0]['name']);
    }

    public function test_mobile_app_gets_dashboards_reports_and_stories(): void
    {
        $plain = $this->staffWith();
        Sanctum::actingAs($plain);
        $this->getJson('/api/v1/workspace/home')->assertOk()
            ->assertJsonPath('access.meal', false)->assertJsonPath('access.learning', false);
        $this->getJson('/api/v1/workspace/meal')->assertForbidden();
        $this->getJson('/api/v1/workspace/learning')->assertForbidden();
        // Anyone on staff may submit a story.
        $this->postJson('/api/v1/workspace/meal/stories', ['title' => 'A story', 'change_achieved' => 'Got a job.'])->assertCreated();

        $manager = $this->staffWith(['meal.manage', 'courses.view']);
        Sanctum::actingAs($manager);
        $this->getJson('/api/v1/workspace/home')->assertOk()
            ->assertJsonPath('access.meal', true)->assertJsonPath('access.meal_manage', true)->assertJsonPath('access.learning', true);
        $this->getJson('/api/v1/workspace/meal')->assertOk()->assertJsonStructure(['overview' => ['enrolments', 'dropout_rate'], 'indicators', 'programmes', 'frameworks']);
        $this->getJson('/api/v1/workspace/learning')->assertOk()->assertJsonStructure(['summary', 'courses', 'cohorts', 'months', 'at_risk', 'options']);

        $id = $this->postJson('/api/v1/workspace/meal/reports', ['type' => 'annual', 'period_date' => '2025-06-01'])
            ->assertCreated()->assertJsonPath('report.title', 'Annual report – 2025')->json('report.id');
        $this->getJson('/api/v1/workspace/meal/reports')->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('can_manage', true);
        $this->getJson("/api/v1/workspace/meal/reports/{$id}")->assertOk()
            ->assertJsonPath('can_approve', true)->assertJsonPath('pdf_path', "/admin/meal/reports/{$id}/pdf")
            ->assertJsonPath('sections.0.key', 'headline');
        $this->postJson("/api/v1/workspace/meal/reports/{$id}/approve")->assertOk()->assertJsonPath('report.status', 'approved');

        $this->getJson('/api/v1/workspace/meal/stories')->assertOk()->assertJsonPath('data.0.title', 'A story')->assertJsonPath('can_review', true);
        $this->postJson('/api/v1/workspace/meal/stories/'.SuccessStory::sole()->id.'/review', ['decision' => 'approved'])->assertStatus(422);
    }
}
