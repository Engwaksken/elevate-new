<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentCohortDeadline;
use App\Models\Branch;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\CourseAnnouncement;
use App\Models\CourseModule;
use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\Programme;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * One shared course delivered at two branches (Kampala, Gulu): shared content,
 * group deadlines, group announcements, group-only lessons and branch instructors.
 */
class BranchScopedLearningTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/participant';

    private Course $course;
    private Cohort $kampalaCohort;
    private Cohort $guluCohort;
    private Branch $kampala;
    private User $kampalaLearner;
    private User $guluLearner;
    private User $lead;
    private User $kampalaInstructor;
    private CourseModule $module;
    private Lesson $sharedLesson;
    private Lesson $kampalaLesson;

    protected function setUp(): void
    {
        parent::setUp();

        $programme = Programme::create(['name' => 'Programme', 'code' => 'PRG']);
        $this->kampala = Branch::create(['name' => 'Kampala', 'code' => 'KLA', 'is_active' => true]);
        $gulu = Branch::create(['name' => 'Gulu', 'code' => 'GUL', 'is_active' => true]);

        $this->course = Course::create(['title' => 'Digital Skills', 'code' => 'DS', 'programme_id' => $programme->id, 'status' => 'published']);
        $this->kampalaCohort = Cohort::create(['name' => 'Kampala Jan', 'code' => 'KLA-1', 'programme_id' => $programme->id, 'branch_id' => $this->kampala->id, 'status' => 'active']);
        $this->guluCohort = Cohort::create(['name' => 'Gulu Jan', 'code' => 'GUL-1', 'programme_id' => $programme->id, 'branch_id' => $gulu->id, 'status' => 'active']);
        $this->course->cohorts()->attach([$this->kampalaCohort->id, $this->guluCohort->id]);

        $this->kampalaLearner = $this->learner($this->kampalaCohort);
        $this->guluLearner = $this->learner($this->guluCohort);

        $this->lead = $this->instructor();
        $this->course->instructors()->attach($this->lead->id, ['is_lead' => true]);

        $this->kampalaInstructor = $this->instructor();
        $this->kampalaInstructor->branches()->attach($this->kampala->id);
        $this->course->instructors()->attach($this->kampalaInstructor->id, ['is_lead' => false]);

        $this->module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Basics', 'position' => 1, 'is_published' => true]);
        $this->sharedLesson = Lesson::create(['course_module_id' => $this->module->id, 'title' => 'Shared lesson', 'content_type' => 'text', 'position' => 1, 'is_published' => true]);
        $this->kampalaLesson = Lesson::create(['course_module_id' => $this->module->id, 'title' => 'Kampala market visit', 'content_type' => 'text', 'position' => 2, 'is_published' => true, 'cohort_id' => $this->kampalaCohort->id]);
    }

    private function learner(Cohort $cohort): User
    {
        $user = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        Enrolment::create(['course_id' => $this->course->id, 'user_id' => $user->id, 'cohort_id' => $cohort->id, 'status' => 'enrolled']);

        return $user;
    }

    private function instructor(): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'instructor'], ['name' => 'Instructor']));

        return $user;
    }

    private function assignment(array $attributes = []): Assessment
    {
        return Assessment::create($attributes + [
            'course_id' => $this->course->id, 'title' => 'Business plan', 'type' => 'assignment',
            'pass_mark' => 50, 'max_attempts' => 1, 'is_published' => true, 'due_at' => now()->addDays(3),
        ]);
    }

    /* ------------------------------------------------------------ 1. group deadlines */

    public function test_a_group_deadline_replaces_the_course_date_for_that_group_only(): void
    {
        $assessment = $this->assignment(['due_at' => now()->subDay()]);
        AssessmentCohortDeadline::create(['assessment_id' => $assessment->id, 'cohort_id' => $this->kampalaCohort->id, 'due_at' => now()->addWeek()]);

        Sanctum::actingAs($this->kampalaLearner, ['participant']);
        $kampala = collect($this->getJson(self::API."/courses/{$this->course->id}")->assertOk()->json('course.assessments'))->firstWhere('id', $assessment->id);
        $this->assertFalse($kampala['is_overdue']);
        $this->assertTrue($kampala['can_submit']);
        // The app treats due_at as her own original date, so it is not shown as "extended".
        $this->assertSame(
            \Illuminate\Support\Carbon::parse($kampala['effective_due_at'])->timestamp,
            \Illuminate\Support\Carbon::parse($kampala['due_at'])->timestamp
        );

        Sanctum::actingAs($this->guluLearner, ['participant']);
        $gulu = collect($this->getJson(self::API."/courses/{$this->course->id}")->assertOk()->json('course.assessments'))->firstWhere('id', $assessment->id);
        $this->assertTrue($gulu['is_overdue']);
        $this->assertFalse($gulu['can_submit']);
    }

    public function test_branch_instructor_sets_their_groups_deadline_and_that_group_is_notified(): void
    {
        $assessment = $this->assignment();

        $this->actingAs($this->kampalaInstructor)
            ->put(route('instructor.courses.assessments.group-deadlines', [$this->course, $assessment]), [
                'cohort_due' => [
                    $this->kampalaCohort->id => now()->addDays(10)->format('Y-m-d\TH:i'),
                    $this->guluCohort->id => now()->addDays(20)->format('Y-m-d\TH:i'), // not their group: ignored
                ],
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('assessment_cohort_deadlines', ['assessment_id' => $assessment->id, 'cohort_id' => $this->kampalaCohort->id]);
        $this->assertDatabaseMissing('assessment_cohort_deadlines', ['assessment_id' => $assessment->id, 'cohort_id' => $this->guluCohort->id]);

        $this->assertTrue(UserNotification::where('user_id', $this->kampalaLearner->id)->where('type', 'assignment_due_date_changed')->exists());
        $this->assertFalse(UserNotification::where('user_id', $this->guluLearner->id)->where('type', 'assignment_due_date_changed')->exists());

        // Clearing it returns the group to the course date.
        $this->actingAs($this->kampalaInstructor)
            ->put(route('instructor.courses.assessments.group-deadlines', [$this->course, $assessment]), [
                'cohort_due' => [$this->kampalaCohort->id => ''],
            ]);
        $this->assertDatabaseMissing('assessment_cohort_deadlines', ['assessment_id' => $assessment->id]);
    }

    public function test_new_assignment_tells_each_group_its_own_due_date(): void
    {
        $courseDue = now()->addDays(5)->setTime(17, 0);
        $kampalaDue = now()->addDays(9)->setTime(17, 0);

        $this->actingAs($this->lead)->post(route('instructor.courses.assessments.store', $this->course), [
            'type' => 'assignment', 'title' => 'Market research', 'pass_mark' => 50, 'max_attempts' => 1,
            'due_at' => $courseDue->format('Y-m-d\TH:i'), 'publish' => 1,
            'cohort_due' => [$this->kampalaCohort->id => $kampalaDue->format('Y-m-d\TH:i')],
        ])->assertSessionHasNoErrors();

        $kampalaNote = UserNotification::where('user_id', $this->kampalaLearner->id)->where('type', 'assignment_published')->sole();
        $guluNote = UserNotification::where('user_id', $this->guluLearner->id)->where('type', 'assignment_published')->sole();

        $this->assertStringContainsString($kampalaDue->format('d M Y H:i'), $kampalaNote->message);
        $this->assertStringContainsString($courseDue->format('d M Y H:i'), $guluNote->message);
    }

    /* ------------------------------------------------------------ 2. group announcements */

    public function test_group_announcement_reaches_that_group_only(): void
    {
        $this->actingAs($this->kampalaInstructor)
            ->post(route('instructor.courses.announcements.store', $this->course), [
                'title' => 'Kampala class moved', 'body' => 'We meet in room 4 on Friday.', 'cohort_id' => $this->kampalaCohort->id,
            ])
            ->assertSessionHas('success');

        $announcement = CourseAnnouncement::sole();
        $this->assertSame($this->kampalaCohort->id, (int) $announcement->cohort_id);

        $this->assertTrue(UserNotification::where('user_id', $this->kampalaLearner->id)->where('type', 'course_announcement')->exists());
        $this->assertFalse(UserNotification::where('user_id', $this->guluLearner->id)->where('type', 'course_announcement')->exists());

        Sanctum::actingAs($this->guluLearner, ['participant']);
        $this->assertSame([], $this->getJson(self::API.'/announcements')->assertOk()->json('data'));
        $this->assertSame([], $this->getJson(self::API."/courses/{$this->course->id}")->json('course.announcements'));

        Sanctum::actingAs($this->kampalaLearner, ['participant']);
        $this->assertCount(1, $this->getJson(self::API.'/announcements')->json('data'));

        // Web course page shows it to Kampala only.
        $this->actingAs($this->kampalaLearner)->get(route('learning.course.dashboard', $this->course))->assertOk()->assertSee('Kampala class moved');
        $this->actingAs($this->guluLearner)->get(route('learning.course.dashboard', $this->course))->assertOk()->assertDontSee('Kampala class moved');
    }

    public function test_branch_instructor_cannot_post_to_the_whole_course_or_another_group(): void
    {
        $this->actingAs($this->kampalaInstructor)
            ->post(route('instructor.courses.announcements.store', $this->course), ['title' => 'All', 'body' => 'Everyone'])
            ->assertForbidden();

        $this->actingAs($this->kampalaInstructor)
            ->post(route('instructor.courses.announcements.store', $this->course), ['title' => 'Gulu', 'body' => 'Gulu only', 'cohort_id' => $this->guluCohort->id])
            ->assertForbidden();

        $this->actingAs($this->lead)
            ->post(route('instructor.courses.announcements.store', $this->course), ['title' => 'All', 'body' => 'Everyone'])
            ->assertSessionHas('success');
    }

    /* ------------------------------------------------------------ 3. group-only lessons */

    public function test_group_lesson_is_visible_and_counted_for_that_group_only(): void
    {
        Sanctum::actingAs($this->guluLearner, ['participant']);
        $titles = collect($this->getJson(self::API."/courses/{$this->course->id}")->assertOk()->json('course.modules.0.lessons'))->pluck('title');
        $this->assertSame(['Shared lesson'], $titles->all());
        $this->getJson(self::API."/lessons/{$this->kampalaLesson->id}")->assertNotFound();

        $this->actingAs($this->guluLearner)->get(route('learning.lesson.show', $this->kampalaLesson))->assertNotFound(); // same as the app: another group's lesson is not hers
        $this->actingAs($this->guluLearner)->get(route('learning.course.dashboard', $this->course))->assertDontSee('Kampala market visit');

        Sanctum::actingAs($this->kampalaLearner, ['participant']);
        $titles = collect($this->getJson(self::API."/courses/{$this->course->id}")->json('course.modules.0.lessons'))->pluck('title');
        $this->assertSame(['Shared lesson', 'Kampala market visit'], $titles->all());

        // Gulu finishes the only shared lesson: 100%, the Kampala extra lesson does not count against her.
        $this->actingAs($this->guluLearner)->post(route('learning.lesson.complete', $this->sharedLesson));
        $this->assertSame(100.0, (float) Enrolment::where('user_id', $this->guluLearner->id)->value('progress_percent'));
    }

    public function test_branch_instructor_adds_group_lessons_but_not_shared_ones_when_the_course_has_a_lead(): void
    {
        $this->actingAs($this->kampalaInstructor)
            ->post(route('instructor.courses.lessons.store', [$this->course, $this->module]), [
                'title' => 'Kampala recap', 'content_type' => 'text', 'is_published' => 1, 'cohort_id' => $this->kampalaCohort->id,
            ])
            ->assertSessionHas('success');
        $this->assertSame($this->kampalaCohort->id, (int) Lesson::where('title', 'Kampala recap')->value('cohort_id'));

        $this->actingAs($this->kampalaInstructor)
            ->post(route('instructor.courses.lessons.store', [$this->course, $this->module]), [
                'title' => 'Shared attempt', 'content_type' => 'text',
            ])
            ->assertForbidden();

        $this->actingAs($this->kampalaInstructor)
            ->put(route('instructor.courses.lessons.update', [$this->course, $this->module, $this->sharedLesson]), [
                'title' => 'Renamed', 'content_type' => 'text',
            ])
            ->assertForbidden();

        $this->actingAs($this->kampalaInstructor)
            ->post(route('instructor.courses.assessments.store', $this->course), [
                'type' => 'quiz', 'title' => 'Quiz', 'pass_mark' => 50, 'max_attempts' => 1,
            ])
            ->assertForbidden();
    }

    public function test_without_a_lead_instructor_branch_instructors_can_still_edit_shared_content(): void
    {
        $this->course->instructors()->updateExistingPivot($this->lead->id, ['is_lead' => false]);

        $this->actingAs($this->kampalaInstructor)
            ->post(route('instructor.courses.lessons.store', [$this->course, $this->module]), [
                'title' => 'Shared by branch', 'content_type' => 'text',
            ])
            ->assertSessionHas('success');

        $this->assertNull(Lesson::where('title', 'Shared by branch')->value('cohort_id'));
    }

    /* ------------------------------------------------------------ 4. instructor scope */

    public function test_branch_instructor_sees_and_marks_only_their_branch(): void
    {
        $assessment = $this->assignment();
        $kampalaAttempt = AssessmentAttempt::create(['assessment_id' => $assessment->id, 'user_id' => $this->kampalaLearner->id, 'attempt_number' => 1, 'status' => 'submitted', 'submitted_at' => now()]);
        $guluAttempt = AssessmentAttempt::create(['assessment_id' => $assessment->id, 'user_id' => $this->guluLearner->id, 'attempt_number' => 1, 'status' => 'submitted', 'submitted_at' => now()]);

        $page = $this->actingAs($this->kampalaInstructor)
            ->get(route('instructor.courses.manage', [$this->course, 'tab' => 'participants']))
            ->assertOk()
            ->assertSee('your branch', false);

        $this->assertSame([$this->kampalaLearner->id], $page->viewData('participants')->pluck('user_id')->map(fn ($id) => (int) $id)->all());

        $submissions = $this->actingAs($this->kampalaInstructor)
            ->get(route('instructor.courses.manage', [$this->course, 'tab' => 'submissions']))
            ->viewData('submissions');
        $this->assertSame([$kampalaAttempt->id], $submissions->pluck('id')->all());

        $review = ['status' => 'graded', 'percentage' => 80];
        $this->actingAs($this->kampalaInstructor)
            ->put(route('instructor.courses.submissions.review', [$this->course, $kampalaAttempt]), $review)
            ->assertSessionHas('success');
        $this->actingAs($this->kampalaInstructor)
            ->put(route('instructor.courses.submissions.review', [$this->course, $guluAttempt]), $review)
            ->assertForbidden();

        // The lead still sees everyone.
        $all = $this->actingAs($this->lead)
            ->get(route('instructor.courses.manage', [$this->course, 'tab' => 'participants']))
            ->viewData('participants');
        $this->assertCount(2, $all);
    }

    public function test_submission_can_be_deleted_while_the_deadline_is_open_so_the_participant_resubmits(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $assessment = $this->assignment();
        $attempt = AssessmentAttempt::create(['assessment_id' => $assessment->id, 'user_id' => $this->kampalaLearner->id, 'attempt_number' => 1, 'status' => 'submitted', 'submitted_at' => now()]);
        $file = $attempt->files()->create(['original_name' => 'plan.pdf', 'disk' => 'local', 'path' => 'submissions/plan.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 4]);
        \Illuminate\Support\Facades\Storage::disk('local')->put($file->path, 'data');

        $listed = $this->actingAs($this->kampalaInstructor)
            ->get(route('instructor.courses.manage', [$this->course, 'tab' => 'submissions']))
            ->assertOk()
            ->assertSee(route('instructor.courses.submissions.destroy', [$this->course, $attempt]), false)
            ->viewData('submissions');
        $this->assertTrue((bool) $listed->first()->can_delete);

        $this->actingAs($this->kampalaInstructor)
            ->delete(route('instructor.courses.submissions.destroy', [$this->course, $attempt]))
            ->assertSessionHas('success');

        $this->assertModelMissing($attempt);
        $this->assertDatabaseMissing('assessment_attempt_files', ['id' => $file->id]);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing('submissions/plan.pdf');
        $this->assertTrue(UserNotification::where('user_id', $this->kampalaLearner->id)->where('type', 'submission_deleted')->exists());

        // The one allowed attempt is free again.
        Sanctum::actingAs($this->kampalaLearner, ['participant']);
        $state = collect($this->getJson(self::API."/courses/{$this->course->id}")->assertOk()->json('course.assessments'))->firstWhere('id', $assessment->id);
        $this->assertTrue($state['can_submit']);
    }

    public function test_submission_cannot_be_deleted_after_the_deadline_or_from_another_branch(): void
    {
        $open = $this->assignment();
        $guluAttempt = AssessmentAttempt::create(['assessment_id' => $open->id, 'user_id' => $this->guluLearner->id, 'attempt_number' => 1, 'status' => 'submitted', 'submitted_at' => now()]);

        // Another branch's participant.
        $this->actingAs($this->kampalaInstructor)
            ->delete(route('instructor.courses.submissions.destroy', [$this->course, $guluAttempt]))
            ->assertForbidden();
        $this->assertModelExists($guluAttempt);

        // Deadline passed (course date), even for the lead.
        $closed = $this->assignment(['title' => 'Closed', 'due_at' => now()->subDay()]);
        $late = AssessmentAttempt::create(['assessment_id' => $closed->id, 'user_id' => $this->kampalaLearner->id, 'attempt_number' => 1, 'status' => 'submitted', 'submitted_at' => now()->subDays(2)]);

        $listed = $this->actingAs($this->lead)
            ->get(route('instructor.courses.manage', [$this->course, 'tab' => 'submissions']))
            ->viewData('submissions');
        $this->assertFalse((bool) $listed->firstWhere('id', $late->id)->can_delete);

        $this->actingAs($this->lead)
            ->delete(route('instructor.courses.submissions.destroy', [$this->course, $late]))
            ->assertForbidden();
        $this->assertModelExists($late);

        // A group deadline that is still open counts, and admins may delete too.
        AssessmentCohortDeadline::create(['assessment_id' => $closed->id, 'cohort_id' => $this->kampalaCohort->id, 'due_at' => now()->addDay()]);
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'administrator'], ['name' => 'Administrator']));

        $this->actingAs($admin)
            ->delete(route('instructor.courses.submissions.destroy', [$this->course, $late]))
            ->assertSessionHas('success');
        $this->assertModelMissing($late);
    }

    public function test_only_active_cohorts_are_shown_to_instructors_and_participants(): void
    {
        $this->guluCohort->update(['status' => 'completed']);

        // Lead: every active group, but not the completed one.
        $lead = $this->actingAs($this->lead)
            ->get(route('instructor.courses.manage', [$this->course, 'tab' => 'participants']))
            ->assertOk();
        $this->assertSame(['Kampala Jan'], $lead->viewData('scopeCohorts')->pluck('name')->all());

        $this->actingAs($this->lead)
            ->get(route('instructor.courses.module-access', $this->course))
            ->assertOk()
            ->assertDontSee('Gulu Jan');

        // A completed group cannot be targeted.
        $this->actingAs($this->lead)
            ->post(route('instructor.courses.announcements.store', $this->course), ['title' => 'Hi', 'body' => 'Hello', 'cohort_id' => $this->guluCohort->id])
            ->assertForbidden();

        // Instructor dashboard cohort filter.
        $this->assertSame(['Kampala Jan'], $this->actingAs($this->lead)->get(route('admin.my-courses'))->viewData('cohortOptions')->pluck('name')->all());

        // Participant app: the course lists active cohorts only.
        Sanctum::actingAs($this->guluLearner, ['participant']);
        $cohorts = $this->getJson(self::API."/courses/{$this->course->id}")->assertOk()->json('course.cohorts');
        $this->assertSame(['Kampala Jan'], collect($cohorts)->pluck('name')->all());
    }

    public function test_submission_notifications_go_to_the_participants_own_branch_instructor(): void
    {
        $assessment = $this->assignment();

        AssessmentAttempt::create(['assessment_id' => $assessment->id, 'user_id' => $this->guluLearner->id, 'attempt_number' => 1, 'status' => 'submitted', 'submitted_at' => now()]);

        $this->assertTrue(UserNotification::where('user_id', $this->lead->id)->where('type', 'assignment_submitted')->exists());
        $this->assertFalse(UserNotification::where('user_id', $this->kampalaInstructor->id)->where('type', 'assignment_submitted')->exists());

        AssessmentAttempt::create(['assessment_id' => $assessment->id, 'user_id' => $this->kampalaLearner->id, 'attempt_number' => 1, 'status' => 'submitted', 'submitted_at' => now()]);
        $this->assertTrue(UserNotification::where('user_id', $this->kampalaInstructor->id)->where('type', 'assignment_submitted')->exists());
    }

    public function test_branch_instructor_sees_every_participant_of_their_branches_and_cohorts(): void
    {
        $gulu = Branch::where('code', 'GUL')->firstOrFail();
        $mbale = Branch::create(['name' => 'Mbale', 'code' => 'MBL', 'is_active' => true]);
        $this->kampalaInstructor->branches()->attach($mbale->id);

        // A Kampala cohort that was never linked to the course.
        $unlinked = Cohort::create(['name' => 'Kampala Feb', 'code' => 'KLA-2', 'branch_id' => $this->kampala->id, 'status' => 'active']);
        $inUnlinked = $this->learner($unlinked);

        // A cohort that runs at Mbale through the branch pivot only.
        $pivotCohort = Cohort::create(['name' => 'Mbale Jan', 'code' => 'MBL-1', 'status' => 'active']);
        $pivotCohort->branches()->attach($mbale->id);
        $this->course->cohorts()->attach($pivotCohort->id);
        $inPivot = $this->learner($pivotCohort);

        // Registered at Kampala but placed in the Gulu cohort.
        $kampalaInGulu = $this->learner($this->guluCohort);
        \App\Models\Profile::updateOrCreate(['user_id' => $kampalaInGulu->id], ['branch_id' => $this->kampala->id]);

        // Registered at Kampala, in a cohort with no branch set.
        $noBranchCohort = Cohort::create(['name' => 'Online', 'code' => 'ONL-1', 'status' => 'active']);
        $kampalaOnline = $this->learner($noBranchCohort);
        \App\Models\Profile::updateOrCreate(['user_id' => $kampalaOnline->id], ['branch_id' => $this->kampala->id]);

        // Registered at Mbale, no cohort.
        $mbaleNoCohort = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        Enrolment::create(['course_id' => $this->course->id, 'user_id' => $mbaleNoCohort->id, 'status' => 'enrolled']);
        \App\Models\Profile::updateOrCreate(['user_id' => $mbaleNoCohort->id], ['branch_id' => $mbale->id]);

        // Not theirs: a Gulu participant in the Gulu cohort.
        $guluOnly = $this->learner($this->guluCohort);
        \App\Models\Profile::updateOrCreate(['user_id' => $guluOnly->id], ['branch_id' => $gulu->id]);

        $seen = $this->actingAs($this->kampalaInstructor)
            ->get(route('instructor.courses.manage', [$this->course, 'tab' => 'participants']))
            ->assertOk()
            ->viewData('participants')
            ->pluck('user_id')->map(fn ($id) => (int) $id)->sort()->values()->all();

        $expected = collect([$this->kampalaLearner, $inUnlinked, $inPivot, $kampalaInGulu, $kampalaOnline, $mbaleNoCohort])
            ->pluck('id')->sort()->values()->all();
        $this->assertSame($expected, $seen);

        $scope = app(\App\Services\Learning\InstructorScope::class);
        $this->assertFalse($scope->coversParticipant($this->kampalaInstructor, $this->course, $this->guluLearner->id));
        $this->assertFalse($scope->coversParticipant($this->kampalaInstructor, $this->course, $guluOnly->id));
    }

    public function test_daily_attendance_and_dashboard_counts_are_branch_scoped(): void
    {
        $kampalaSession = \App\Models\AttendanceSession::create(['course_id' => $this->course->id, 'cohort_id' => $this->kampalaCohort->id, 'title' => 'Kampala day 1', 'session_date' => now()->toDateString()]);
        $guluSession = \App\Models\AttendanceSession::create(['course_id' => $this->course->id, 'cohort_id' => $this->guluCohort->id, 'title' => 'Gulu day 1', 'session_date' => now()->toDateString()]);
        \App\Models\AttendanceRecord::create(['attendance_session_id' => $kampalaSession->id, 'user_id' => $this->kampalaLearner->id, 'status' => 'present']);
        \App\Models\AttendanceRecord::create(['attendance_session_id' => $guluSession->id, 'user_id' => $this->guluLearner->id, 'status' => 'present']);

        $daily = $this->actingAs($this->kampalaInstructor)
            ->get(route('instructor.attendance.daily', $this->course))
            ->assertOk();
        $this->assertSame([$this->kampalaLearner->id], array_keys($daily->viewData('matrix')));
        $this->assertSame([$kampalaSession->id], $daily->viewData('sessions')->pluck('id')->all());

        $create = $this->actingAs($this->kampalaInstructor)
            ->get(route('instructor.attendance.create', $this->course))
            ->assertOk();
        $this->assertSame(1, $create->viewData('stats')['sessions']);
        $this->assertSame(1, $create->viewData('stats')['present']);

        // The lead still sees both branches.
        $this->assertCount(2, $this->actingAs($this->lead)->get(route('instructor.attendance.daily', $this->course))->viewData('matrix'));

        $this->assertSame(1, $this->actingAs($this->kampalaInstructor)->get(route('admin.my-courses'))->viewData('stats')['learners']);
        $this->assertSame(2, $this->actingAs($this->lead)->get(route('admin.my-courses'))->viewData('stats')['learners']);
    }

    public function test_chat_is_limited_to_the_branch_instructors_own_participants(): void
    {
        $directory = app(\App\Services\ChatDirectory::class);
        $ids = fn (User $viewer) => $directory->query($viewer)->pluck('id')->map(fn ($id) => (int) $id);

        // Branch instructor: their own branch's participant only.
        $contacts = $ids($this->kampalaInstructor);
        $this->assertTrue($contacts->contains($this->kampalaLearner->id));
        $this->assertFalse($contacts->contains($this->guluLearner->id));
        $this->assertTrue($directory->allows($this->kampalaInstructor, collect([$this->kampalaLearner->id])));
        $this->assertFalse($directory->allows($this->kampalaInstructor, collect([$this->guluLearner->id])));

        $group = $directory->search($this->kampalaInstructor, null, 'course-'.$this->course->id)->pluck('id')->all();
        $this->assertSame([$this->kampalaLearner->id], $group);

        // The lead reaches everyone.
        $lead = $ids($this->lead);
        $this->assertTrue($lead->contains($this->kampalaLearner->id) && $lead->contains($this->guluLearner->id));

        // Participants see the instructors who work with them.
        $this->assertTrue($ids($this->kampalaLearner)->contains($this->kampalaInstructor->id));
        $this->assertTrue($ids($this->kampalaLearner)->contains($this->lead->id));
        $this->assertFalse($ids($this->guluLearner)->contains($this->kampalaInstructor->id));
        $this->assertTrue($ids($this->guluLearner)->contains($this->lead->id));
    }

    public function test_instructor_without_a_branch_keeps_full_access(): void
    {
        $this->kampalaInstructor->branches()->detach();

        $participants = $this->actingAs($this->kampalaInstructor)
            ->get(route('instructor.courses.manage', [$this->course, 'tab' => 'participants']))
            ->assertOk()
            ->viewData('participants');

        $this->assertCount(2, $participants);
    }

    public function test_instructor_without_a_branch_adds_shared_lessons_on_a_course_with_a_lead(): void
    {
        $this->kampalaInstructor->branches()->detach();

        $this->actingAs($this->kampalaInstructor)
            ->post(route('instructor.courses.lessons.store', [$this->course, $this->module]), [
                'lessons' => [['title' => 'Week 2 slides', 'content_type' => 'file']],
                'is_published' => 1,
            ])
            ->assertSessionHas('success');

        $this->assertNull(Lesson::where('title', 'Week 2 slides')->value('cohort_id'));

        $this->actingAs($this->kampalaInstructor)
            ->put(route('instructor.courses.lessons.update', [$this->course, $this->module, $this->sharedLesson]), [
                'title' => 'Shared lesson (updated)', 'content_type' => 'text',
            ])
            ->assertSessionHas('success');
    }

    public function test_branch_instructor_with_no_group_at_their_branch_can_still_add_lessons(): void
    {
        $this->course->cohorts()->detach($this->kampalaCohort->id);

        $this->actingAs($this->kampalaInstructor)
            ->post(route('instructor.courses.lessons.store', [$this->course, $this->module]), [
                'title' => 'Kampala instructor shared notes', 'content_type' => 'text',
            ])
            ->assertSessionHas('success');

        // Still limited to their own branch's participants: the learner in the
        // Kampala cohort stays visible even though that cohort is not linked to the course.
        $participants = $this->actingAs($this->kampalaInstructor)
            ->get(route('instructor.courses.manage', [$this->course, 'tab' => 'participants']))
            ->assertOk()
            ->viewData('participants');
        $this->assertSame([$this->kampalaLearner->id], $participants->pluck('user_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_upload_limit_never_exceeds_what_php_accepts(): void
    {
        $service = app(\App\Services\Learning\LearningFileService::class);
        $php = \App\Services\Learning\LearningFileService::iniBytes((string) ini_get('upload_max_filesize'));

        $this->assertSame(64 * 1024 * 1024, \App\Services\Learning\LearningFileService::iniBytes('64M'));
        $this->assertSame(2048, \App\Services\Learning\LearningFileService::iniBytes('2K'));
        $this->assertLessThanOrEqual(intdiv($php, 1024), $service->maxFileKb());
        $this->assertLessThanOrEqual((int) config('elearning.max_file_kb'), $service->maxFileKb());
    }
}
