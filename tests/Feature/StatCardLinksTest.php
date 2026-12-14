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
}
