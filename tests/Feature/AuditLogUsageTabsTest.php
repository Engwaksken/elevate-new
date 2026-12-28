<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LoginAudit;
use App\Models\ParticipantDeviceToken;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AuditLogUsageTabsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28 12:00:00');

        // The project has no personal_access_tokens migration of its own; use Sanctum's.
        if (! Schema::hasTable('personal_access_tokens')) {
            (include base_path('vendor/laravel/sanctum/database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
        }

        $this->admin = $this->person('Ada Admin', 'staff');
        $this->admin->roles()->attach(Role::firstOrCreate(['slug' => 'super-administrator'], ['name' => 'Super Administrator']));
    }

    private function person(string $name, string $type): User
    {
        return User::factory()->create(['name' => $name, 'user_type' => $type, 'status' => 'active', 'email_verified_at' => now()]);
    }

    private function signIn(User $user, ?string $channel, $at, bool $successful = true): void
    {
        LoginAudit::create(['user_id' => $user->id, 'email' => $user->email, 'successful' => $successful, 'channel' => $channel, 'ip_address' => '10.0.0.9',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0', 'attempted_at' => $at]);
    }

    private function phone(User $user, string $device, string $version, $at): void
    {
        ParticipantDeviceToken::create(['user_id' => $user->id, 'device_id' => $device, 'token' => 't', 'platform' => 'android', 'app_version' => $version, 'last_seen_at' => $at]);
    }

    private function tab(array $query)
    {
        return $this->actingAs($this->admin)->get(route('admin.audit-logs.index', $query))->assertOk();
    }

    public function test_web_users_tab_lists_website_sign_ins_only(): void
    {
        $staff = $this->person('Wendy Web', 'staff');
        $participant = $this->person('Paula Portal', 'participant');
        $appOnly = $this->person('Anna App', 'participant');
        $this->signIn($staff, 'web', now()->subHour());
        $this->signIn($staff, 'app-web', now()->subDays(3));
        $this->signIn($participant, null, now()->subDays(40));
        $this->signIn($appOnly, 'app', now()->subHour());
        $this->signIn($appOnly, 'web', now()->subHour(), false);

        $page = $this->tab(['tab' => 'web'])->assertSee('Wendy Web')->assertSee('Paula Portal')->assertDontSee('Anna App')
            ->assertSee('Chrome on Windows')->assertSee('Opened from the mobile app');
        $this->assertSame(['today' => 1, 'week' => 2, 'month' => 2, 'people' => 1], $page->viewData('stats'));

        $this->tab(['tab' => 'web', 'user_type' => 'participant'])->assertSee('Paula Portal')->assertDontSee('Wendy Web');
        $this->tab(['tab' => 'web', 'period' => 'today'])->assertSee('Wendy Web')->assertDontSee('Paula Portal');
        $this->tab(['tab' => 'web', 'search' => 'paula'])->assertSee('Paula Portal')->assertDontSee('Wendy Web');

        $csv = $this->tab(['tab' => 'web', 'export' => 'csv'])->streamedContent();
        $this->assertStringContainsString('Wendy Web', $csv);
        $this->assertStringNotContainsString('Anna App', $csv);
    }

    public function test_mobile_app_tab_counts_people_by_when_they_last_used_the_app(): void
    {
        // Signed in long ago, still using the app today.
        $daily = $this->person('Dora Daily', 'participant');
        $this->signIn($daily, 'app', now()->subDays(50));
        $daily->createToken('App')->accessToken->forceFill(['last_used_at' => now()->subHour()])->save();
        $this->phone($daily, 'phone-1', '1.10.0', now()->subHour());

        $weekly = $this->person('Wanda Weekly', 'staff');
        $this->signIn($weekly, 'app', now()->subDays(4));
        $this->phone($weekly, 'phone-2', '1.8.0', now()->subDays(4));
        // The same phone, used earlier by someone else.
        $this->phone($daily, 'phone-2', '1.7.0', now()->subDays(10));

        $gone = $this->person('Gina Gone', 'participant');
        $this->signIn($gone, 'app', now()->subDays(60));
        $this->signIn($gone, 'app', now()->subDays(2), false);
        $web = $this->person('Walter Website', 'staff');
        $this->signIn($web, 'web', now());

        $page = $this->tab(['tab' => 'app'])->assertSeeInOrder(['Dora Daily', 'Wanda Weekly', 'Gina Gone'])->assertDontSee('Walter Website');
        $this->assertSame(['people' => 3, 'today' => 1, 'week' => 2, 'month' => 2, 'sign_ins' => 1, 'failed' => 1], $page->viewData('stats'));

        // The three breakdowns start collapsed.
        $this->assertSame(3, substr_count($page->getContent(), '<details class="pa-card audit-fold">'));

        $breakdowns = $page->viewData('breakdowns');
        $this->assertSame(['1.10.0' => 1, '1.8.0' => 1], $breakdowns['App version'][1]->all());
        $this->assertSame(['Android' => 2], $breakdowns['Phone type'][1]->all());
        $this->assertEquals(['Participant' => 1, 'Staff' => 1], $breakdowns['Account type'][1]->all());

        $this->tab(['tab' => 'app', 'version' => '1.8.0'])->assertSee('Wanda Weekly')->assertDontSee('Dora Daily');
        $this->tab(['tab' => 'app', 'period' => 'today'])->assertSee('Dora Daily')->assertDontSee('Wanda Weekly');

        $csv = $this->tab(['tab' => 'app', 'export' => 'csv'])->streamedContent();
        $this->assertStringContainsString('1.10.0', $csv);
        $this->assertStringContainsString('Gina Gone', $csv);
    }

    public function test_activity_is_marked_and_filtered_by_website_or_app(): void
    {
        foreach (['Dart/3.12 (dart:io)' => 'FromApp', 'Mozilla/5.0 Chrome/120.0' => 'FromWeb', 'Symfony' => 'FromSystem'] as $agent => $module) {
            AuditLog::create(['module' => $module, 'action' => 'updated', 'user_agent' => $agent, 'occurred_at' => now()]);
        }

        $modules = fn (array $query) => $this->tab($query)->viewData('logs')->pluck('module')->intersect(['FromApp', 'FromWeb', 'FromSystem'])->sort()->values()->all();
        $this->assertSame(['FromApp', 'FromSystem', 'FromWeb'], $modules([]));
        $this->assertSame(['FromApp'], $modules(['source' => 'app']));
        $this->assertSame(['FromWeb'], $modules(['source' => 'web']));
        $this->assertSame(['FromSystem'], $modules(['source' => 'system']));
    }

    public function test_the_new_tabs_are_for_administrators_and_it_only(): void
    {
        $staff = $this->person('Olga Officer', 'staff');
        foreach (['web', 'app'] as $tab) {
            $this->actingAs($staff)->get(route('admin.audit-logs.index', ['tab' => $tab]))->assertForbidden();
            $this->get(route('admin.audit-logs.index', ['tab' => $tab, 'export' => 'csv']))->assertForbidden();
        }
    }
}
