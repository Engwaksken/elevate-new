<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Instructors can save the video links they paste: long ones and ones without https://. */
class LessonVideoLinkTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;
    private CourseModule $module;
    private User $instructor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->course = Course::create(['title' => 'Bookkeeping', 'status' => 'published']);
        $this->module = CourseModule::create([
            'course_id' => $this->course->id, 'title' => 'Module 1', 'position' => 1, 'is_published' => true,
        ]);
        $this->instructor = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $this->instructor->roles()->attach(Role::firstOrCreate(['slug' => 'instructor'], ['name' => 'Instructor']));
        $this->course->instructors()->attach($this->instructor->id);
    }

    public function test_link_without_scheme_is_saved_with_https(): void
    {
        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.lessons.store', [$this->course, $this->module]), [
                'title' => 'Intro', 'content_type' => 'video', 'video_url' => '  www.youtube.com/watch?v=abc123 ',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('https://www.youtube.com/watch?v=abc123', Lesson::where('title', 'Intro')->value('video_url'));
    }

    public function test_long_recording_link_is_saved_on_create_bulk_create_and_update(): void
    {
        $long = 'https://example-my.sharepoint.com/:v:/g/personal/trainer/'.str_repeat('Ab3dEf', 60).'?e=XyZ123&nav=eyJyZWZlcnJhbEluZm8iOnt9fQ';
        $this->assertGreaterThan(255, strlen($long));

        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.lessons.store', [$this->course, $this->module]), [
                'title' => 'Recording', 'content_type' => 'video', 'video_url' => $long,
            ])
            ->assertSessionHasNoErrors();
        $lesson = Lesson::where('title', 'Recording')->firstOrFail();
        $this->assertSame($long, $lesson->video_url);

        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.lessons.store', [$this->course, $this->module]), [
                'lessons' => [['title' => 'Bulk', 'content_type' => 'video', 'video_url' => 'youtu.be/xyz']],
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame('https://youtu.be/xyz', Lesson::where('title', 'Bulk')->value('video_url'));

        $this->actingAs($this->instructor)
            ->put(route('instructor.courses.lessons.update', [$this->course, $this->module, $lesson]), [
                'title' => 'Recording', 'content_type' => 'video', 'video_url' => 'drive.google.com/file/d/123/view',
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame('https://drive.google.com/file/d/123/view', $lesson->fresh()->video_url);
    }

    public function test_text_that_is_not_a_link_is_still_rejected(): void
    {
        $this->actingAs($this->instructor)
            ->post(route('instructor.courses.lessons.store', [$this->course, $this->module]), [
                'title' => 'Bad', 'content_type' => 'video', 'video_url' => 'not a link at all',
            ])
            ->assertSessionHasErrors('video_url');
    }
}
