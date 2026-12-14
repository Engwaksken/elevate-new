<?php

namespace Tests\Feature;

use App\Models\CourseApplication;
use App\Models\CourseApplicationAnswer;
use App\Models\CourseCall;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseCallQuestionBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function staffWith(array $permissions): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        $role = Role::firstOrCreate(['slug' => 'calls-'.md5(implode(',', $permissions))], ['name' => 'Calls '.implode(',', $permissions)]);
        $role->permissions()->sync(collect($permissions)->map(fn ($slug) => Permission::firstOrCreate(['slug' => $slug], ['name' => $slug, 'module' => 'course_calls'])->id)->all());
        $user->roles()->attach($role);

        return $user;
    }

    public function test_questions_are_added_edited_reordered_and_deleted(): void
    {
        $manager = $this->staffWith(['course_calls.view', 'course_calls.manage']);
        $call = CourseCall::create(['title' => 'Digital Skills Intake', 'status' => 'published']);
        $show = route('admin.course-calls.show', $call).'#questions';

        // A choice question needs at least two choices.
        $this->actingAs($manager)->post(route('admin.course-calls.questions.store', $call), ['question_type' => 'single_choice', 'question_text' => 'District', 'options_text' => ''])
            ->assertSessionHasErrorsIn('newQuestion', 'options_text');
        $this->actingAs($manager)->post(route('admin.course-calls.questions.store', $call), ['question_type' => 'single_choice', 'question_text' => 'District', 'options_text' => 'Kampala'])
            ->assertSessionHasErrorsIn('newQuestion', 'options_text');

        $this->actingAs($manager)->post(route('admin.course-calls.questions.store', $call), [
            'question_type' => 'single_choice', 'question_text' => 'District', 'options_text' => "Kampala\n\nGulu\nKampala", 'is_required' => '1',
        ])->assertRedirect($show);
        $this->actingAs($manager)->post(route('admin.course-calls.questions.store', $call), [
            'question_type' => 'long_text', 'question_text' => 'Why do you want to join?', 'options_text' => 'ignored', 'is_required' => '0',
        ])->assertRedirect($show);

        [$district, $why] = $call->questions()->get()->all();
        $this->assertSame(['Kampala', 'Gulu'], $district->options);
        $this->assertTrue($district->is_required);
        $this->assertNull($why->options);
        $this->assertFalse($why->is_required);

        $this->actingAs($manager)->put(route('admin.course-calls.questions.update', [$call, $why]), [
            'question_type' => 'long_text', 'question_text' => 'Why do you want to join this course?', 'is_required' => '1',
        ])->assertRedirect($show);
        $this->assertSame('Why do you want to join this course?', $why->fresh()->question_text);

        $this->actingAs($manager)->post(route('admin.course-calls.questions.move', [$call, $why]), ['direction' => 'up'])->assertRedirect($show);
        $this->assertSame([$why->id, $district->id], $call->questions()->pluck('id')->all());

        $this->actingAs($manager)->get(route('admin.course-calls.show', $call))->assertOk()
            ->assertSeeInOrder(['Why do you want to join this course?', 'District'])
            ->assertSee('Add a question')->assertSee('Choose one (dropdown)');

        // Answered questions are kept.
        $application = CourseApplication::create(['course_call_id' => $call->id, 'user_id' => User::factory()->create()->id, 'status' => 'submitted']);
        CourseApplicationAnswer::create(['course_application_id' => $application->id, 'course_call_question_id' => $district->id, 'answer_text' => 'Gulu']);
        $this->actingAs($manager)->delete(route('admin.course-calls.questions.destroy', [$call, $district]))->assertSessionHasErrors('question');
        $this->assertNotNull($district->fresh());

        $this->actingAs($manager)->delete(route('admin.course-calls.questions.destroy', [$call, $why]))->assertRedirect($show);
        $this->assertNull($why->fresh());
    }

    public function test_viewers_cannot_change_questions_and_questions_belong_to_their_call(): void
    {
        $viewer = $this->staffWith(['course_calls.view']);
        $manager = $this->staffWith(['course_calls.view', 'course_calls.manage']);
        $call = CourseCall::create(['title' => 'Call A', 'status' => 'published']);
        $other = CourseCall::create(['title' => 'Call B', 'status' => 'published']);
        $question = $other->questions()->create(['question_type' => 'short_text', 'question_text' => 'Name?', 'position' => 1]);

        $this->actingAs($viewer)->post(route('admin.course-calls.questions.store', $call), ['question_type' => 'short_text', 'question_text' => 'X'])->assertForbidden();
        $this->actingAs($viewer)->get(route('admin.course-calls.show', $other))->assertOk()->assertSee('Name?')->assertDontSee('Add a question');

        $this->actingAs($manager)->delete(route('admin.course-calls.questions.destroy', [$call, $question]))->assertNotFound();
    }
}
