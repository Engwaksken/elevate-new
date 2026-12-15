<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Branch;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\CalendarFeedService;
use App\Services\TimetableReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Participants only reach the timetable sessions and assessments of courses they are
 * actively enrolled in, meant for the whole course or their own cohort.
 */
class ParticipantCohortAccessTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private Cohort $mine;
    private Cohort $other;
    private User $participant;

    protected function setUp(): void
    {
        parent::setUp();

        $programme = Programme::create(['name' => 'Program', 'code' => 'PRG']);
        $branch = Branch::create(['name' => 'Kampala', 'code' => 'KLA']);
        $this->mine = Cohort::create(['name' => 'Kampala A', 'code' => 'A', 'branch_id' => $branch->id, 'programme_id' => $programme->id]);
        $this->other = Cohort::create(['name' => 'Kampala B', 'code' => 'B', 'branch_id' => $branch->id, 'programme_id' => $programme->id]);
        $this->course = Course::create(['title' => 'Skills', 'status' => 'published', 'programme_id' => $programme->id]);
        $this->course->cohorts()->attach([$this->mine->id, $this->other->id]);
        $this->participant = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        Enrolment::create(['course_id' => $this->course->id, 'user_id' => $this->participant->id, 'cohort_id' => $this->mine->id, 'status' => 'enrolled']);
    }

    private function assessment(string $title, array $attributes = []): Assessment
    {
        return Assessment::create($attributes + [
            'course_id' => $this->course->id, 'title' => $title, 'type' => 'assignment',
            'pass_mark' => 50, 'max_attempts' => 3, 'is_published' => true,
        ]);
    }

    private function slot(string $title, ?int $cohortId, int $hoursAhead = 24)
    {
        return $this->course->timeSlots()->create([
            'title' => $title, 'cohort_id' => $cohortId, 'timezone' => 'Africa/Kampala',
            'starts_at' => now()->utc()->addHours($hoursAhead), 'ends_at' => now()->utc()->addHours($hoursAhead + 1),
        ]);
    }

    public function test_assessments_of_an_unpublished_course_are_not_reachable(): void
    {
        $assessment = $this->assessment('Shared work');
        $this->course->update(['status' => 'draft']);

        $this->assertFalse(app(\App\Services\Learning\AssessmentAccess::class)->canOpen($this->participant, $assessment->fresh()));
        $this->assertSame(0, Assessment::visibleToParticipant($this->participant)->count());
    }

    public function test_participant_sees_only_whole_course_and_own_cohort_assessments(): void
    {
        $this->assessment('Shared work');
        $this->assessment('Group A work', ['cohort_id' => $this->mine->id]);
        $theirs = $this->assessment('Group B work', ['cohort_id' => $this->other->id]);
        $draftModule = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Later', 'position' => 2, 'is_published' => false]);
        $this->assessment('Hidden module work', ['course_module_id' => $draftModule->id]);

        Sanctum::actingAs($this->participant);
        $list = collect($this->getJson('/api/v1/participant/assignments')->assertOk()->json('data'));
        $this->assertEqualsCanonicalizing(['Shared work', 'Group A work'], $list->pluck('title')->all());
        $this->assertSame(['Group A work' => 'Kampala A', 'Shared work' => 'Whole course'], $list->pluck('for_label', 'title')->sortKeys()->all());

        $page = $this->actingAs($this->participant)->get(route('learning.course.dashboard', $this->course))->assertOk();
        $page->assertSee('Group A work')->assertDontSee('Group B work')->assertSee('For <strong>Kampala A</strong>', false)->assertSee('For <strong>Whole course</strong>', false);
        Sanctum::actingAs($this->participant);

        $course = $this->getJson('/api/v1/participant/courses/'.$this->course->id)->assertOk()->json('course.assessments');
        $this->assertEqualsCanonicalizing(['Shared work', 'Group A work'], collect($course)->pluck('title')->all());

        $this->postJson('/api/v1/participant/assignments/'.$theirs->id.'/submit', ['submission_text' => 'Mine'])->assertNotFound();
    }

    public function test_web_assessment_of_another_cohort_cannot_be_opened_or_submitted(): void
    {
        $theirs = $this->assessment('Group B work', ['cohort_id' => $this->other->id]);
        $ours = $this->assessment('Group A work', ['cohort_id' => $this->mine->id]);

        $this->actingAs($this->participant)->get(route('learning.assessment.show', $theirs))->assertNotFound();
        $this->actingAs($this->participant)->post(route('learning.assessment.submit', $theirs), ['submission_text' => 'x'])->assertNotFound();
        $this->assertSame(0, AssessmentAttempt::count());
        $this->actingAs($this->participant)->get(route('learning.assessment.show', $ours))->assertOk()->assertSee('For <strong>Kampala A</strong>', false);
    }

    public function test_someone_not_enrolled_cannot_submit_an_assessment(): void
    {
        $assessment = $this->assessment('Shared work');
        $stranger = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);

        $this->actingAs($stranger)->post(route('learning.assessment.submit', $assessment), ['submission_text' => 'x'])->assertNotFound();
        $this->assertSame(0, AssessmentAttempt::count());
    }

    public function test_withdrawn_participant_loses_access_and_progress_does_not_reactivate(): void
    {
        $assessment = $this->assessment('Shared work');
        Enrolment::where('user_id', $this->participant->id)->update(['status' => 'withdrawn']);

        Sanctum::actingAs($this->participant);
        $this->getJson('/api/v1/participant/courses/'.$this->course->id)->assertForbidden();
        $this->assertSame([], $this->getJson('/api/v1/participant/assignments')->assertOk()->json('data'));
        $this->assertSame([], collect($this->getJson('/api/v1/participant/courses')->assertOk()->json())->flatten()->filter(fn ($v) => $v === 'Skills')->values()->all());
        $this->actingAs($this->participant)->get(route('learning.assessment.show', $assessment))->assertNotFound();

        $this->assertSame('withdrawn', Enrolment::where('user_id', $this->participant->id)->value('status'));

        // My Learning no longer lists it; enrolling again is refused with a message.
        $this->actingAs($this->participant)->get(route('learning.my-courses'))->assertOk()
            ->assertDontSee('Skills')->assertDontSee(route('learning.course.dashboard', $this->course));
        $this->course->update(['self_enrolment_enabled' => true]);
        $this->actingAs($this->participant)->post(route('learning.enrol', $this->course))
            ->assertRedirect(route('learning.course.show', $this->course))->assertSessionHas('error');
        $this->assertSame('withdrawn', Enrolment::where('user_id', $this->participant->id)->value('status'));
    }

    public function test_participant_timetable_calendar_and_reminders_follow_the_cohort(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-05 06:00:00', 'UTC'));
        $this->slot('Everyone', null);
        $this->slot('Group A', $this->mine->id);
        $this->slot('Group B', $this->other->id);

        Sanctum::actingAs($this->participant);
        $timetable = collect($this->getJson('/api/v1/participant/courses/'.$this->course->id)->assertOk()->json('course.timetable'))->pluck('title');
        $this->assertEqualsCanonicalizing(['Everyone', 'Group A'], $timetable->all());

        $page = $this->actingAs($this->participant)->get(route('learning.course.dashboard', $this->course))->assertOk();
        $page->assertSee('<th>For</th>', false)->assertSee('Whole course')->assertSee('Kampala A')->assertDontSee('Group B');

        $calendar = app(CalendarFeedService::class)->entries($this->participant, now()->subDay(), now()->addDays(3))
            ->pluck('title')->all();
        $this->assertContains('Group A', $calendar);
        $this->assertNotContains('Group B', $calendar);

        // A group B participant is reminded of their own session only.
        $b = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        Enrolment::create(['course_id' => $this->course->id, 'user_id' => $b->id, 'cohort_id' => $this->other->id, 'status' => 'enrolled']);
        $this->course->timeSlots()->update(['starts_at' => now()->utc()->addMinutes(9), 'ends_at' => now()->utc()->addMinutes(60)]);
        app(TimetableReminderService::class)->sendDue();
        $this->assertSame(2, UserNotification::where('user_id', $this->participant->id)->where('type', 'course_timetable_reminder')->count());
        $this->assertSame(2, UserNotification::where('user_id', $b->id)->where('type', 'course_timetable_reminder')->count());
        $this->travelBack();
    }

    public function test_staff_add_a_session_for_one_cohort_and_clashes_respect_audiences(): void
    {
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::create(['name' => 'Super Administrator', 'slug' => 'super-administrator'])->id);
        $row = ['session_date' => now()->addDays(3)->format('Y-m-d'), 'start_time' => '09:00', 'end_time' => '10:00'];
        $post = fn (?int $cohort) => $this->actingAs($admin)->post(route('admin.elearning.timetable.store', $this->course), [
            'title' => 'Session', 'timezone' => 'Africa/Kampala', 'cohort_id' => $cohort, 'slots' => [$row],
        ]);

        $post($this->mine->id)->assertSessionHasNoErrors();
        $post($this->other->id)->assertSessionHasNoErrors(); // other group, same time: fine
        $post($this->mine->id)->assertSessionHasErrors('slots.0.start_time');
        $post(null)->assertSessionHasErrors('slots.0.start_time'); // whole course overlaps both groups

        $this->assertSame([$this->mine->id, $this->other->id], $this->course->timeSlots()->orderBy('id')->pluck('cohort_id')->map(fn ($v) => (int) $v)->all());

        $stranger = Cohort::create(['name' => 'Elsewhere', 'code' => 'X', 'branch_id' => $this->mine->branch_id, 'programme_id' => $this->mine->programme_id]);
        $post($stranger->id)->assertSessionHasErrors('cohort_id');
    }

    public function test_participant_sees_only_lessons_from_their_branch_instructors(): void
    {
        $kampala = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $kampala->branches()->attach($this->mine->branch_id);
        $nairobi = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $nairobi->branches()->attach(Branch::create(['name' => 'Nairobi', 'code' => 'NRB'])->id);
        $head = User::factory()->create(['user_type' => 'staff', 'status' => 'active']); // no branch

        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Week 1', 'position' => 1, 'is_published' => true]);
        $lesson = fn (string $title, ?int $by) => $module->lessons()->create(['title' => $title, 'content_type' => 'text', 'position' => 1, 'is_published' => true, 'created_by' => $by]);
        $lesson('Kampala lesson', $kampala->id);
        $foreign = $lesson('Nairobi lesson', $nairobi->id);
        $lesson('Head office lesson', $head->id);
        $lesson('Older lesson', null);

        $page = $this->actingAs($this->participant)->get(route('learning.course.dashboard', $this->course))->assertOk();
        $page->assertSee('Kampala lesson')->assertSee('Head office lesson')->assertSee('Older lesson')->assertDontSee('Nairobi lesson');

        Sanctum::actingAs($this->participant);
        $titles = collect($this->getJson('/api/v1/participant/courses/'.$this->course->id)->assertOk()->json('course.modules.0.lessons'))->pluck('title');
        $this->assertEqualsCanonicalizing(['Kampala lesson', 'Head office lesson', 'Older lesson'], $titles->all());
        $this->actingAs($this->participant)->get(route('learning.lesson.show', $foreign))->assertNotFound();

        // Progress is measured on the three lessons she can see.
        $this->assertSame(3, \App\Models\Lesson::query()->visibleToCohort($this->mine->id)->count());
    }

    public function test_only_open_modules_are_listed(): void
    {
        \App\Models\CourseCohortLearningSetting::create(['course_id' => $this->course->id, 'cohort_id' => $this->mine->id, 'sequential_modules' => true, 'instructor_release_required' => false]);
        $first = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Week one', 'position' => 1, 'is_published' => true]);
        $second = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Week two', 'position' => 2, 'is_published' => true]);
        $first->lessons()->create(['title' => 'Opening lesson', 'content_type' => 'text', 'position' => 1, 'is_published' => true]);
        $second->lessons()->create(['title' => 'Later lesson', 'content_type' => 'text', 'position' => 1, 'is_published' => true]);

        $this->actingAs($this->participant)->get(route('learning.course.dashboard', $this->course))->assertOk()
            ->assertSee('Opening lesson')->assertDontSee('Later lesson')->assertDontSee('Week two')
            ->assertSee('1 more module will open');

        Sanctum::actingAs($this->participant);
        $course = $this->getJson('/api/v1/participant/courses/'.$this->course->id)->assertOk()->json('course');
        $this->assertSame(['Week one'], collect($course['modules'])->pluck('title')->all());
        $this->assertSame(1, $course['locked_modules_count']);
    }

    public function test_own_branch_wins_when_a_group_runs_at_several_branches(): void
    {
        $gulu = Branch::create(['name' => 'Gulu', 'code' => 'GUL']);
        $this->mine->branches()->attach([$this->mine->branch_id, $gulu->id]); // one group at both branches
        $this->participant->profile()->create(['first_name' => 'Amina', 'branch_id' => $this->mine->branch_id]);
        $guluTrainer = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $guluTrainer->branches()->attach($gulu->id);
        $kampalaTrainer = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $kampalaTrainer->branches()->attach($this->mine->branch_id);

        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Week 1', 'position' => 1, 'is_published' => true]);
        $module->lessons()->create(['title' => 'Gulu lesson', 'content_type' => 'text', 'position' => 1, 'is_published' => true, 'created_by' => $guluTrainer->id]);
        $module->lessons()->create(['title' => 'Kampala lesson', 'content_type' => 'text', 'position' => 2, 'is_published' => true, 'created_by' => $kampalaTrainer->id]);
        $this->course->timeSlots()->create(['title' => 'Gulu session', 'created_by' => $guluTrainer->id, 'timezone' => 'Africa/Kampala', 'starts_at' => now()->utc()->addDay(), 'ends_at' => now()->utc()->addDay()->addHour()]);
        $this->course->timeSlots()->create(['title' => 'Kampala session', 'created_by' => $kampalaTrainer->id, 'timezone' => 'Africa/Kampala', 'starts_at' => now()->utc()->addDays(2), 'ends_at' => now()->utc()->addDays(2)->addHour()]);

        $this->actingAs($this->participant)->get(route('learning.course.dashboard', $this->course))->assertOk()
            ->assertSee('Kampala lesson')->assertDontSee('Gulu lesson')
            ->assertSee('Kampala session')->assertDontSee('Gulu session');

        Sanctum::actingAs($this->participant);
        $course = $this->getJson('/api/v1/participant/courses/'.$this->course->id)->assertOk()->json('course');
        $this->assertSame(['Kampala lesson'], collect($course['modules'][0]['lessons'])->pluck('title')->all());
        $this->assertSame(['Kampala session'], collect($course['timetable'])->pluck('title')->all());
        $calendar = app(CalendarFeedService::class)->entries($this->participant, now()->subDay(), now()->addDays(5))->pluck('title')->all();
        $this->assertContains('Kampala session', $calendar);
        $this->assertNotContains('Gulu session', $calendar);

        // Assignments follow the same rule, and only Kampala hears about Kampala's.
        $this->actingAs($kampalaTrainer); // notifications skip whoever is acting
        $guluWork = $this->assessment('Gulu assignment', ['created_by' => $guluTrainer->id]);
        $this->assessment('Kampala assignment', ['created_by' => $kampalaTrainer->id]);
        $this->assessment('Head office assignment');
        Sanctum::actingAs($this->participant);
        $this->assertEqualsCanonicalizing(['Kampala assignment', 'Head office assignment'],
            collect($this->getJson('/api/v1/participant/assignments')->assertOk()->json('data'))->pluck('title')->all());
        $this->assertEqualsCanonicalizing(['Kampala assignment', 'Head office assignment'],
            collect($this->getJson('/api/v1/participant/courses/'.$this->course->id)->json('course.assessments'))->pluck('title')->all());
        $this->actingAs($this->participant)->get(route('learning.course.dashboard', $this->course))
            ->assertSee('Kampala assignment')->assertDontSee('Gulu assignment');
        $this->actingAs($this->participant)->get(route('learning.assessment.show', $guluWork))->assertNotFound();
        $this->actingAs($this->participant)->post(route('learning.assessment.submit', $guluWork), ['submission_text' => 'x'])->assertNotFound();

        $this->assertSame(1, UserNotification::where('user_id', $this->participant->id)->where('type', 'assignment_published')->where('title', 'like', '%Kampala assignment')->count());
        $this->assertSame(0, UserNotification::where('user_id', $this->participant->id)->where('type', 'assignment_published')->where('title', 'like', '%Gulu assignment')->count());
    }

    public function test_older_lessons_take_their_author_from_the_uploaded_files(): void
    {
        $trainer = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Week 1', 'position' => 1, 'is_published' => true]);
        $withFile = $module->lessons()->create(['title' => 'Has file', 'content_type' => 'file', 'position' => 1, 'is_published' => true]);
        $withoutFile = $module->lessons()->create(['title' => 'No file', 'content_type' => 'text', 'position' => 2, 'is_published' => true]);
        \App\Models\LearningFile::create(['course_id' => $this->course->id, 'lesson_id' => $withFile->id, 'original_name' => 'a.pdf', 'stored_name' => 'a.pdf', 'disk' => 'local', 'path' => 'x/a.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10, 'uploaded_by' => $trainer->id]);

        (require base_path('database/migrations/2026_12_29_000001_backfill_lesson_authors_from_files.php'))->up();

        $this->assertSame($trainer->id, (int) $withFile->fresh()->created_by);
        $this->assertNull($withoutFile->fresh()->created_by);
    }

    public function test_administrator_deletes_participants_one_at_a_time_or_together(): void
    {
        (require base_path('database/migrations/2026_12_29_000002_grant_administrators_user_delete.php'))->up();
        $role = Role::create(['name' => 'Administrator', 'slug' => 'administrator']);
        (require base_path('database/migrations/2026_12_29_000002_grant_administrators_user_delete.php'))->up();
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach($role->id);
        $others = User::factory()->count(2)->create(['user_type' => 'participant', 'status' => 'active']);

        $this->actingAs($admin)->get(route('admin.participants.index'))->assertOk()
            ->assertSee('Delete Selected')->assertSee('aria-label="Delete '.e($this->participant->name).'"', false);

        $this->actingAs($admin)->delete(route('admin.participants.bulk-destroy'), ['ids' => [$this->participant->id]])->assertSessionHas('success');
        $this->actingAs($admin)->delete(route('admin.participants.bulk-destroy'), ['ids' => $others->pluck('id')->all()])->assertSessionHas('success', '2 user(s) deleted.');
        $this->assertSame(0, User::where('user_type', 'participant')->count());
        $this->assertSame(0, Enrolment::count());
    }
}
