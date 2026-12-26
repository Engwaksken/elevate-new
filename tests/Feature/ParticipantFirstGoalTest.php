<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ParticipantFirstGoalTest extends TestCase
{
    use RefreshDatabase;

    private function participant(): User
    {
        return User::factory()->withoutGoal()->create(['user_type' => 'participant', 'status' => 'active']);
    }

    public function test_participant_without_a_goal_is_sent_to_set_one_and_returns_afterwards(): void
    {
        $user = $this->participant();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('goals.first'));
        $this->get(route('goals.first'))->assertOk()->assertSee('Set your first goal')->assertSee('Sign out instead');

        $this->post(route('profile.goals.store'), ['title' => 'Land an internship', 'category' => 'career', 'continue' => 1])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $this->assertFalse($user->fresh()->needsFirstGoal());
        $this->get(route('dashboard'))->assertOk();
        $this->get(route('goals.first'))->assertRedirect(route('dashboard'));
    }

    public function test_the_goal_page_mentions_the_ai_mentor_only_when_ai_is_on(): void
    {
        $this->actingAs($this->participant())->get(route('goals.first'))->assertOk()->assertDontSee('AI Career Mentor');

        $config = \App\Models\AiIntegration::firstOrNew(['feature' => 'system_ai']);
        $config->fill(['provider' => 'openai', 'model' => 'gpt-4o-mini', 'enabled' => true]);
        $config->setApiKey('sk-test-key');
        $config->save();

        $this->get(route('goals.first'))->assertOk()->assertSee('AI Career Mentor');
    }

    public function test_signing_in_without_a_goal_lands_on_the_goal_page(): void
    {
        $user = $this->participant();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('goals.first'));
    }

    public function test_lessons_are_blocked_until_a_goal_is_set(): void
    {
        $user = $this->participant();
        $course = Course::create(['title' => 'Bookkeeping', 'status' => 'published']);
        $module = CourseModule::create(['course_id' => $course->id, 'title' => 'Module 1', 'position' => 1, 'is_published' => true]);
        $lesson = Lesson::create([
            'course_module_id' => $module->id, 'title' => 'Ledgers', 'content' => 'Body',
            'content_type' => 'text', 'position' => 1, 'is_published' => true,
        ]);
        Enrolment::create(['course_id' => $course->id, 'user_id' => $user->id, 'status' => 'enrolled']);

        $this->actingAs($user)->get(route('learning.lesson.show', $lesson))->assertRedirect(route('goals.first'));
        $this->postJson(route('learning.lesson.complete', $lesson))->assertForbidden()->assertJson(['code' => 'GOAL_REQUIRED']);

        Sanctum::actingAs($user);
        $this->getJson(route('api.participant.lessons.show', $lesson))->assertForbidden()->assertJson(['code' => 'GOAL_REQUIRED']);

        $user->goals()->create(['title' => 'Learn bookkeeping', 'source' => 'self', 'created_by' => $user->id]);
        $this->getJson(route('api.participant.lessons.show', $lesson))->assertOk();
    }

    public function test_a_cancelled_goal_does_not_count(): void
    {
        $user = $this->participant();
        $user->goals()->create(['title' => 'Old goal', 'status' => 'cancelled', 'source' => 'self', 'created_by' => $user->id]);

        $this->assertTrue($user->needsFirstGoal());
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('goals.first'));
    }

    public function test_staff_and_partners_are_not_gated(): void
    {
        $staff = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $this->assertFalse($staff->needsFirstGoal());

        $mentor = User::factory()->create(['user_type' => 'mentor', 'status' => 'active']);
        $this->actingAs($mentor)->get(route('mentorship.dashboard'))->assertOk();
    }

    public function test_modules_without_lessons_are_not_shown(): void
    {
        $user = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        $course = Course::create(['title' => 'Bookkeeping', 'status' => 'published']);
        $full = CourseModule::create(['course_id' => $course->id, 'title' => 'Module with lessons', 'position' => 1, 'is_published' => true]);
        CourseModule::create(['course_id' => $course->id, 'title' => 'Empty module', 'position' => 2, 'is_published' => true]);
        $hidden = CourseModule::create(['course_id' => $course->id, 'title' => 'Draft-only module', 'position' => 3, 'is_published' => true]);
        Lesson::create(['course_module_id' => $full->id, 'title' => 'Ledgers', 'content' => 'Body', 'content_type' => 'text', 'position' => 1, 'is_published' => true]);
        Lesson::create(['course_module_id' => $hidden->id, 'title' => 'Draft', 'content' => 'Body', 'content_type' => 'text', 'position' => 1, 'is_published' => false]);
        Enrolment::create(['course_id' => $course->id, 'user_id' => $user->id, 'status' => 'enrolled']);

        $this->actingAs($user)->get(route('learning.course.dashboard', $course))
            ->assertOk()->assertSee('Module with lessons')->assertDontSee('Empty module')->assertDontSee('Draft-only module');

        Sanctum::actingAs($user);
        $modules = $this->getJson('/api/v1/participant/courses/'.$course->id)->assertOk()->json('course.modules');
        $this->assertSame(['Module with lessons'], array_column($modules, 'title'));
    }

    public function test_every_lesson_route_carries_the_gate(): void
    {
        foreach (['learning.lesson.show', 'learning.lesson.reading-time', 'learning.lesson.complete',
            'api.participant.lessons.show', 'api.participant.lessons.download',
            'api.participant.lessons.files.download', 'api.participant.lessons.progress'] as $name) {
            $this->assertContains('goal.set', Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
    }
}
