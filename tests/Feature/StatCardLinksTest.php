<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatCardLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_meal_dashboard_cards_link_to_their_pages(): void
    {
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'super-administrator'], ['name' => 'Super Administrator']));

        $html = $this->actingAs($admin)->get(route('admin.meal.dashboard'))->assertOk()->getContent();

        foreach (['admin.participants.index', 'admin.elearning.enrolments.index', 'admin.elearning.certificates.index', 'admin.jobs.outcomes.index', 'admin.mentorship.matches.index', 'admin.indicators.index', 'admin.attendance-analytics.index'] as $name) {
            $this->assertStringContainsString('data-href="'.route($name).'"', $html, $name);
        }
        $this->assertStringNotContainsString('data-href=""', $html);
    }

    public function test_report_pages_cards_link_to_their_pages(): void
    {
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'super-administrator'], ['name' => 'Super Administrator']));
        $this->actingAs($admin);

        $html = $this->get(route('admin.executive-dashboard'))->assertOk()->getContent();
        foreach (['admin.participants.index', 'admin.hr.leave.index', 'admin.procurement.requests.index', 'admin.indicators.index'] as $name) {
            $this->assertStringContainsString('href="'.route($name).'"', $html, $name);
        }
        $this->assertStringContainsString('href="'.e(route('admin.elearning.enrolments.index', ['status' => 'completed'])).'"', $html);
        $this->assertSame(0, substr_count($html, '<div class="admin-stat">'), 'every executive card is a link');

        $this->get(route('admin.attendance-analytics.index'))->assertOk()
            ->assertSee('href="'.route('admin.course-attendance-report.index').'"', false)
            ->assertSee('href="'.route('admin.participant-attendance-summary.index').'"', false);

        $this->get(route('admin.reports.mentorship-tracking'))->assertOk()
            ->assertSee('href="'.route('admin.mentorship.mentors.index').'"', false);

        $course = \App\Models\Course::create(['title' => 'Digital skills', 'status' => 'published']);
        $call = \App\Models\CourseCall::create(['title' => 'Call', 'course_id' => $course->id, 'status' => 'open']);
        $this->get(route('admin.course-calls.show', $call))->assertOk()
            ->assertSee('data-href="'.route('admin.course-calls.applications', $call).'"', false)
            ->assertSee('data-href="'.route('admin.course-calls.edit', $call).'"', false);

        $this->get(route('admin.search', ['q' => 'digital']))->assertOk()
            ->assertSee('data-href="#search-results"', false)->assertSee('id="search-results"', false);
    }
}
