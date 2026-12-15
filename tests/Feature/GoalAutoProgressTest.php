<?php

namespace Tests\Feature;

use App\Models\CareerActionItem;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\ParticipantGoal;
use App\Models\User;
use App\Services\CourseProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GoalAutoProgressTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->withoutGoal()->create(['user_type' => 'participant', 'status' => 'active']);
        $this->course = Course::create(['title' => 'Bookkeeping', 'status' => 'published']);
        $module = CourseModule::create(['course_id' => $this->course->id, 'title' => 'Module 1', 'position' => 1, 'is_published' => true]);
        foreach ([1, 2, 3, 4] as $position) {
            Lesson::create(['course_module_id' => $module->id, 'title' => 'Lesson '.$position, 'content' => 'Body', 'content_type' => 'text', 'position' => $position, 'is_published' => true]);
        }
        Enrolment::create(['course_id' => $this->course->id, 'user_id' => $this->user->id, 'status' => 'enrolled']);
    }

    private function completeLessons(int $count): void
    {
        foreach (Lesson::orderBy('position')->limit($count)->get() as $lesson) {
            \App\Models\LessonProgress::updateOrCreate(['user_id' => $this->user->id, 'lesson_id' => $lesson->id], ['completed_at' => now()]);
        }
        app(CourseProgressService::class)->recalculate($this->course, $this->user);
    }

    public function test_a_course_goal_follows_course_completion(): void
    {
        $this->actingAs($this->user)->post(route('profile.goals.store'), ['title' => 'Finish bookkeeping', 'course_id' => $this->course->id])
            ->assertSessionHasNoErrors();
        $goal = ParticipantGoal::firstOrFail();
        $this->assertSame('course', $goal->progressSource());
        $this->assertSame('not_started', $goal->status);

        $this->completeLessons(1);
        $goal->refresh();
        $this->assertEquals(25, (float) $goal->progress_percent);
        $this->assertSame('in_progress', $goal->status);

        $this->completeLessons(4);
        $goal->refresh();
        $this->assertEquals(100, (float) $goal->progress_percent);
        $this->assertSame('completed', $goal->status);
        $this->assertNotNull($goal->completed_at);
    }

    public function test_typed_progress_is_ignored_on_a_course_goal_but_cancel_sticks(): void
    {
        $goal = $this->user->goals()->create(['title' => 'Finish bookkeeping', 'course_id' => $this->course->id, 'source' => 'self', 'created_by' => $this->user->id]);

        Sanctum::actingAs($this->user);
        $this->putJson('/api/v1/participant/goals/'.$goal->id.'/progress', ['progress_percent' => 90])
            ->assertOk()->assertJsonPath('goal.progress_percent', 0)->assertJsonPath('goal.progress_source', 'course')
            ->assertJsonPath('goal.course_title', 'Bookkeeping');

        $this->putJson('/api/v1/participant/goals/'.$goal->id.'/progress', ['status' => 'cancelled'])->assertOk();
        $this->completeLessons(2);
        $this->assertSame('cancelled', $goal->fresh()->status);
    }

    public function test_only_enrolled_courses_can_be_tracked(): void
    {
        $other = Course::create(['title' => 'Not mine', 'status' => 'published']);

        $this->actingAs($this->user)->post(route('profile.goals.store'), ['title' => 'Sneaky', 'course_id' => $other->id])
            ->assertSessionHasErrors('course_id');
    }

    public function test_a_goal_with_approved_ai_steps_tracks_how_many_are_done(): void
    {
        $goal = $this->user->goals()->create(['title' => 'Get an internship', 'source' => 'self', 'created_by' => $this->user->id, 'progress_percent' => 10]);
        $this->assertSame('manual', $goal->progressSource());

        $step = fn (string $status) => CareerActionItem::create(['user_id' => $this->user->id, 'participant_goal_id' => $goal->id, 'title' => 'Step', 'due_on' => now()->addWeek(), 'status' => $status]);
        $step(CareerActionItem::SUGGESTED);
        $this->assertSame('manual', $goal->fresh()->progressSource());

        $a = $step(CareerActionItem::APPROVED);
        $step(CareerActionItem::APPROVED);
        $step(CareerActionItem::DISMISSED);
        $goal->refresh();
        $this->assertSame('steps', $goal->progressSource());
        $this->assertEquals(0, (float) $goal->progress_percent);

        $a->update(['status' => CareerActionItem::COMPLETED, 'completed_at' => now()]);
        $goal->refresh();
        $this->assertEquals(50, (float) $goal->progress_percent);
        $this->assertSame('in_progress', $goal->status);
    }

    public function test_measured_and_manual_goals_still_work_as_before(): void
    {
        $measured = $this->user->goals()->create(['title' => 'Applications', 'baseline_value' => 0, 'target_value' => 10, 'current_value' => 4, 'source' => 'self', 'created_by' => $this->user->id]);
        $this->assertEquals(40, (float) $measured->progress_percent);

        $manual = $this->user->goals()->create(['title' => 'Confidence', 'progress_percent' => 30, 'source' => 'self', 'created_by' => $this->user->id]);
        $this->assertEquals(30, (float) $manual->progress_percent);
        $this->assertSame('in_progress', $manual->status);
    }
}
