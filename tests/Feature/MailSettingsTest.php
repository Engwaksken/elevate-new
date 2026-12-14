<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private array $smtp = [
        'mailer' => 'smtp',
        'host' => 'mail.example.org',
        'port' => 465,
        'encryption' => 'ssl',
        'username' => 'noreply@example.org',
        'password' => 'secret-pass',
        'from_address' => 'noreply@example.org',
        'from_name' => 'ElevateHer360',
        'verify_peer' => '1',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email' => 'admin@example.org']);
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'administrator'], ['name' => 'Administrator']));
        $this->actingAs($user);
    }

    public function test_page_warns_when_mail_is_only_logged(): void
    {
        config(['mail.default' => 'log']);

        $this->get(route('admin.platform-settings.index'))->assertOk()
            ->assertSee('Outgoing email')
            ->assertSee('Emails are not being delivered.')
            ->assertSee('Send test email');
    }

    public function test_saved_settings_override_env_and_password_is_encrypted(): void
    {
        $this->put(route('admin.platform-settings.mail'), $this->smtp)
            ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('platform_settings_tab', 'email');

        $stored = SystemSetting::where('key', 'mail.password')->first();
        $this->assertTrue($stored->is_encrypted);
        $this->assertSame('secret-pass', Crypt::decryptString($stored->value));

        app('mail.manager'); // applying happens when the mailer is resolved
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('mail.example.org', config('mail.mailers.smtp.host'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('secret-pass', config('mail.mailers.smtp.password'));
        $this->assertSame('noreply@example.org', config('mail.from.address'));

        // Saving again with a blank password keeps the stored one.
        $this->put(route('admin.platform-settings.mail'), ['password' => ''] + $this->smtp)->assertSessionHasNoErrors();
        $this->assertSame('secret-pass', config('mail.mailers.smtp.password'));

        $this->get(route('admin.platform-settings.index'))->assertSee('configured - leave blank to keep')->assertDontSee('secret-pass');
    }

    public function test_test_email_is_sent_to_the_chosen_recipient(): void
    {
        Mail::fake();

        $this->postJson(route('admin.platform-settings.mail-test'), $this->smtp + ['test_recipient' => 'someone@example.org'])
            ->assertOk()->assertJson(['ok' => true]);

        Mail::assertSent(SystemMail::class, fn (SystemMail $m) => $m->hasTo('someone@example.org'));
        $this->assertTrue((bool) SystemSetting::where('key', 'mail.last_test_ok')->first()->typed_value);
    }

    public function test_failed_test_reports_the_reason(): void
    {
        $this->postJson(route('admin.platform-settings.mail-test'), ['host' => '127.0.0.1', 'port' => 1, 'encryption' => 'none'] + $this->smtp + ['test_recipient' => 'someone@example.org'])
            ->assertOk()->assertJson(['ok' => false])
            ->assertJsonFragment(['ok' => false]);

        $this->assertStringContainsString('Server said:', SystemSetting::where('key', 'mail.last_test_message')->first()->value);
    }

    public function test_log_mailer_test_explains_that_nothing_is_delivered(): void
    {
        $this->postJson(route('admin.platform-settings.mail-test'), ['mailer' => 'log'] + $this->smtp + ['test_recipient' => 'someone@example.org'])
            ->assertOk()->assertJson(['ok' => false])
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'never delivers'));
    }

    public function test_non_admins_cannot_change_or_test_mail(): void
    {
        $this->actingAs(User::factory()->create(['user_type' => 'staff', 'status' => 'active']));

        $this->put(route('admin.platform-settings.mail'), $this->smtp)->assertForbidden();
        $this->postJson(route('admin.platform-settings.mail-test'), $this->smtp + ['test_recipient' => 'x@example.org'])->assertForbidden();
    }
}
