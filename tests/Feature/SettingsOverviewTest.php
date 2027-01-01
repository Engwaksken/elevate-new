<?php

namespace Tests\Feature;

use App\Models\{Role, SystemSetting, User};
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** System Settings in plain words, for people who are not developers. */
class SettingsOverviewTest extends TestCase
{
    use RefreshDatabase;

    private SettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::create(['name' => 'Super Administrator', 'slug' => 'super-administrator']));
        $this->actingAs($admin);
        $this->settings = app(SettingsService::class);
    }

    public function test_it_shows_plain_names_values_and_where_to_change_them(): void
    {
        $this->settings->set('branding.system_name', 'WITU Learning', 'string', 'branding');
        $this->settings->set('maintenance.enabled', true, 'boolean', 'maintenance');
        $this->settings->set('leave.public_holidays', [['date' => '2027-01-26', 'name' => 'Liberation Day']], 'json', 'leave');

        $this->get(route('admin.settings.index'))->assertOk()
            ->assertSee('WITU Learning')->assertSee('The site is closed to visitors right now.')->assertSee('1 day listed')
            ->assertSee(route('admin.platform-settings.index', ['tab' => 'branding']), false)->assertSee(route('admin.hr.leave-settings.index'), false)
            ->assertDontSee('branding.system_name')->assertDontSee('Liberation Day');
        $this->get(route('admin.platform-settings.index', ['tab' => 'maintenance']))->assertOk()->assertSee('const requestedTab="maintenance"', false);
    }

    public function test_settings_with_their_own_page_cannot_be_changed_or_deleted_here(): void
    {
        $since = $this->settings->set('finance.authorization_since', '2027-01-01T08:00:00+03:00', 'string', 'finance');

        $this->put(route('admin.settings.update', $since), ['value' => ''])->assertSessionHasErrors('value');
        $this->delete(route('admin.settings.destroy', $since))->assertSessionHasErrors('value');
        $this->delete(route('admin.settings.bulk-destroy'), ['ids' => [$since->id]]);
        $this->post(route('admin.settings.store'), ['key' => 'attendance.confirmed_at', 'type' => 'string', 'value' => 'x'])->assertSessionHasErrors('value');

        $this->assertSame('2027-01-01T08:00:00+03:00', $since->fresh()->value);
        $this->assertSame(1, SystemSetting::count());
    }

    public function test_other_settings_change_only_their_value_and_bad_values_are_explained(): void
    {
        $number = $this->settings->set('custom.limit', 5, 'integer', 'custom');
        $secret = $this->settings->set('custom.secret', 'keep-me', 'string', 'custom', false, true);
        $list = $this->settings->set('custom.list', ['a'], 'json', 'custom');
        $this->get(route('admin.settings.index'))->assertSee('Custom limit')->assertSee('Saved (hidden)')->assertDontSee('keep-me');

        $this->put(route('admin.settings.update', $number), ['value' => 'many'])->assertSessionHasErrors('value');
        $this->put(route('admin.settings.update', $list), ['value' => '[broken'])->assertSessionHasErrors('value');
        $this->put(route('admin.settings.update', $number), ['value' => '8', 'key' => 'custom.other', 'type' => 'string'])->assertSessionHasNoErrors();
        $this->put(route('admin.settings.update', $secret), ['value' => ''])->assertSessionHas('success');

        $this->assertSame(8, $this->settings->get('custom.limit'));
        $this->assertSame('keep-me', $this->settings->get('custom.secret'));
        $this->assertSame(['a'], $this->settings->get('custom.list'));

        $this->delete(route('admin.settings.destroy', $number))->assertSessionHas('success');
        $this->assertSame('normal', $this->settings->get('custom.limit', 'normal'));
    }
}
