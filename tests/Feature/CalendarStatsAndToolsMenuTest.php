<?php

namespace Tests\Feature;

use App\Models\{Event, Role, User};
use App\Services\CalendarFeedService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarStatsAndToolsMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::create(['name' => 'Super Administrator', 'slug' => 'super-administrator']));
        $this->actingAs($admin);
    }

    public function test_statistics_count_only_the_month_shown(): void
    {
        $entry = fn ($at, $type = 'workshop', $status = 'scheduled') => ['starts_at' => \Carbon\Carbon::parse($at), 'event_type' => $type, 'status' => $status];
        $stats = CalendarFeedService::monthStats(collect([
            $entry('2027-02-28 10:00'), $entry('2027-04-01 10:00'), $entry('2026-03-10 10:00'),
            $entry('2027-03-02 10:00'), $entry('2027-03-10 14:00'), $entry('2027-03-20 10:00', 'course_timetable'),
            $entry('2027-03-21 10:00', 'workshop', 'cancelled'),
        ]), \Carbon\Carbon::parse('2027-03-01'));

        $this->assertSame(['total' => 3, 'upcoming' => 2, 'today' => 1, 'sessions' => 1, 'other' => 2, 'cancelled' => 1], $stats);
    }

    public function test_every_calendar_has_statistics_and_the_months_keep_the_filter_row(): void
    {
        Event::create(['title' => 'Fair', 'event_type' => 'career_fair', 'starts_at' => '2027-03-20 10:00', 'delivery_mode' => 'physical', 'is_published' => true]);

        foreach ([[route('calendar.index'), 'Course sessions'], [route('hr.leave-calendar'), 'Staff on leave'], [route('admin.events.calendar'), 'Still to come']] as [$url, $card]) {
            $this->get($url)->assertOk()->assertSee('admin-stats-grid', false)->assertSee($card)
                ->assertSee('schedule-toolbar', false)->assertSee('aria-label="Previous month"', false);
        }
        $this->get(route('admin.operations.calendar'))->assertOk()->assertSee('Due in 7 days');
    }

    public function test_exports_and_imports_sit_in_the_three_dots_menu(): void
    {
        $html = $this->get(route('admin.users.index'))->assertOk()->getContent();
        preg_match('/<div class="row-menu tools-menu" id="([\w-]+)".*?<\/details>.*?<\/div>/s', $html, $menu);
        $this->assertStringContainsString('popovertarget="'.$menu[1].'"', $html);
        foreach (['Export CSV', 'Export PDF', 'data-modal-open="importUsersModal"'] as $item) {
            $this->assertStringContainsString($item, $menu[0]);
        }
        $this->assertSame(1, substr_count($html, 'data-modal-open="importUsersModal"'));

        foreach (['admin.assets.index', 'admin.jobs.index', 'admin.tasks.index', 'admin.workplans.index', 'admin.attendance-analytics', 'admin.executive-dashboard',
            'admin.operations.board', 'admin.operations.management', 'staff.org-chart.index', 'admin.learning-reports.index'] as $route) {
            if (\Illuminate\Support\Facades\Route::has($route)) {
                $this->get(route($route))->assertOk();
            }
        }
    }
}
