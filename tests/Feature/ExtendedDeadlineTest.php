<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentCohortDeadline;
use App\Models\AssignmentExtensionRequest;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Extending a deadline reopens submission for everyone it is meant for, and earlier work stays visible. */
class ExtendedDeadlineTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private Cohort $cohort;
    private User $participant;
    private User $instructor;
    private Assessment $assessment;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $programme = Programme::create(['name' => 'Programme', 'code' => 'PRG']);
        $this->course = Course::create(['title' => 'Media Skills', 'programme_id' => $programme->id, 'status' => 'published']);
        $this->cohort = Cohort::create(['name' => 'Kampala Jan', 'code' => 'KLA-1', 'programme_id' => $programme->id, 'status' => 'active']);
        $this->course->cohorts()->attach($this->cohort->id);
        $this->participant = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        Enrolment::create(['course_id' => $this->course->id, 'user_id' => $this->participant->id, 'cohort_id' => $this->cohort->id, 'status' => 'enrolled']);
        $this->instructor = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $this->instructor->roles()->attach(Role::firstOrCreate(['slug' => 'instructor'], ['name' => 'Instructor']));
        $this->course->instructors()->attach($this->instructor->id);
        $this->assessment = Assessment::create(['course_id' => $this->course->id, 'title' => 'Pitch', 'type' => 'assignment', 'max_attempts' => 2, 'pass_mark' => 50, 'is_published' => true, 'due_at' => now()->subDay()]);
    }

    private function groupDate($due): AssessmentCohortDeadline
    {
        return AssessmentCohortDeadline::create(['assessment_id' => $this->assessment->id, 'cohort_id' => $this->cohort->id, 'due_at' => $due]);
    }

    private function saveDue($due, array $over = [])
    {
        return $this->actingAs($this->instructor)->put(route('instructor.courses.assessments.update', [$this->course, $this->assessment]), $over + [
            'title' => 'Pitch', 'type' => 'assignment', 'pass_mark' => 50, 'max_attempts' => 2, 'is_published' => 1, 'due_at' => $due?->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
    }

    private function assertCanSubmit(bool $can): void
    {
        $page = $this->actingAs($this->participant)->get(route('learning.assessment.show', $this->assessment))->assertOk();
        $url = 'action="'.route('learning.assessment.submit', $this->assessment).'"';
        $can ? $page->assertSee($url, false) : $page->assertDontSee($url, false);
    }

    private function attempt(array $over = []): AssessmentAttempt
    {
        return AssessmentAttempt::create($over + ['assessment_id' => $this->assessment->id, 'user_id' => $this->participant->id, 'attempt_number' => 1, 'status' => 'submitted', 'submitted_at' => now()->subDays(2)]);
    }

    public function test_a_later_deadline_beats_an_older_personal_extension(): void
    {
        AssignmentExtensionRequest::create(['assessment_id' => $this->assessment->id, 'user_id' => $this->participant->id, 'reason' => 'Ill', 'status' => 'approved', 'approved_due_at' => now()->subHours(3)]);
        $this->assertCanSubmit(false);
        $this->saveDue(now()->addDay());
        $this->assertCanSubmit(true);
        $this->post(route('learning.assessment.submit', $this->assessment), ['submission_files' => [UploadedFile::fake()->create('essay.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->assessment->attempts()->count());

        // The extension still counts while it is the later of the two.
        AssignmentExtensionRequest::query()->update(['approved_due_at' => now()->addDays(3)]);
        $this->travel(2)->days();
        $this->assertCanSubmit(true);
        $this->saveDue(null);
        $this->travel(5)->days();
        $this->assertCanSubmit(true); // no deadline at all
    }

    public function test_extending_the_deadline_moves_groups_with_an_earlier_date(): void
    {
        $this->groupDate(now()->subDay());
        $this->saveDue(now()->addDay(), ['move_groups' => 1]);
        $this->assertSame(0, AssessmentCohortDeadline::count());
        $this->assertSame(1, UserNotification::where('user_id', $this->participant->id)->where('type', 'assignment_due_date_changed')->count());
        $this->assertCanSubmit(true);

        // A group with a later date of its own keeps it, and other edits move nothing.
        $later = $this->groupDate(now()->addWeek());
        $this->saveDue(now()->addDays(2), ['move_groups' => 1]);
        $this->assertModelExists($later);
        $later->update(['due_at' => now()->addHour()]);
        $this->saveDue(now()->addDays(2), ['move_groups' => 1, 'title' => 'New title']);
        $this->assertModelExists($later);
    }

    public function test_the_instructor_is_warned_when_a_group_or_used_attempts_still_block_submission(): void
    {
        $this->groupDate(now()->subDay());
        $this->attempt();
        $this->saveDue(now()->addDay(), ['max_attempts' => 1]);
        $this->assertStringContainsString('Kampala Jan', session('warning'));
        $this->assertStringContainsString('1 participant has used all', session('warning'));
        $this->get(route('instructor.courses.manage', ['course' => $this->course, 'tab' => 'assignments']))->assertOk()
            ->assertSee('Kampala Jan closed')->assertSee('Still closed for Kampala Jan')->assertSee('name="move_groups"', false);
        $this->put(route('instructor.courses.assessments.group-deadlines', [$this->course, $this->assessment]), ['cohort_due' => [$this->cohort->id => now()->addDays(2)->format('Y-m-d\TH:i')]]);
        $this->assertStringContainsString('used all', session('warning'));
        $this->saveDue(now()->addDay(), ['max_attempts' => 2]);
        $this->assertCanSubmit(true);
    }

    public function test_the_date_of_a_group_the_participant_left_does_not_apply(): void
    {
        $this->groupDate(now()->subDay());
        $this->assessment->update(['due_at' => now()->addDay()]);
        $this->assertCanSubmit(false);
        $new = Cohort::create(['name' => 'Second', 'code' => 'S2', 'programme_id' => $this->course->programme_id, 'status' => 'active']);
        Enrolment::query()->update(['cohort_id' => $new->id]);
        $this->assertCanSubmit(true);
    }

    public function test_submitted_files_stay_visible_and_a_missing_file_is_named(): void
    {
        Storage::disk('local')->put('participant-submissions/a.pdf', 'x');
        $attempt = $this->attempt();
        foreach (['mine.pdf' => 'participant-submissions/a.pdf', 'lost.pdf' => 'participant-submissions/gone.pdf'] as $name => $path) {
            $attempt->files()->create(['original_name' => $name, 'disk' => 'local', 'path' => $path, 'size_bytes' => 1]);
        }
        $this->actingAs($this->participant)->get(route('learning.course.dashboard', $this->course))->assertOk()
            ->assertSee('Your submissions (1)')->assertSee(route('learning.assessment.show', $this->assessment).'#submissions', false);
        $this->get(route('learning.assessment.show', $this->assessment))->assertOk()
            ->assertSee('id="submissions"', false)->assertSee('mine.pdf')->assertSee('lost.pdf')->assertSee('no longer on the server');
    }
}
