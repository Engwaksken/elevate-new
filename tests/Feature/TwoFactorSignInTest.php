<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\LoginAudit;
use App\Models\Role;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TwoFactorSignInTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Secret-pass1';

    protected function setUp(): void
    {
        parent::setUp();
        // Sanctum's table is installed outside database/migrations.
        if (! Schema::hasTable('personal_access_tokens')) {
            (require base_path('vendor/laravel/sanctum/database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
        }
    }

    private function user(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now(), 'password' => Hash::make(self::PASSWORD),
        ]);
    }

    private function admin(string $slug = 'super-admin'): User
    {
        $user = $this->user();
        $user->roles()->attach(Role::firstOrCreate(['slug' => $slug], ['name' => $slug]));

        return $user;
    }

    /** @return array{0: User, 1: string, 2: list<string>} */
    private function withApp(array $attributes = []): array
    {
        $user = $this->user($attributes);
        $secret = Totp::secret();
        $codes = app(TwoFactor::class)->enable($user, 'app', $secret);

        return [$user, $secret, $codes];
    }

    private function nextCode(string $secret): string
    {
        $this->travel(Totp::PERIOD * 2)->seconds();

        return Totp::code($secret, Totp::step());
    }

    private function mailedCode(): string
    {
        $mail = Mail::sent(SystemMail::class, fn ($m) => str_starts_with($m->heading, 'Your code is'))->last();

        return substr($mail->heading, -6);
    }

    private function staffLogin(User $user)
    {
        return $this->post(route('admin.login.attempt'), ['email' => $user->email, 'password' => self::PASSWORD]);
    }

    public function test_codes_match_the_published_standard(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037'] as $time => $code) {
            $this->assertSame($code, Totp::code($secret, Totp::step($time)));
        }
    }

    public function test_someone_turns_it_on_with_an_authenticator_app(): void
    {
        Mail::fake();
        $user = $this->user();
        $this->actingAs($user)->post(route('two-factor.start'), ['method' => 'app', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post(route('two-factor.start'), ['method' => 'app', 'current_password' => self::PASSWORD])->assertRedirect(route('two-factor.settings'));
        $secret = $this->get(route('two-factor.settings'))->assertOk()->assertSee('<svg', false)->viewData('secret');

        $this->post(route('two-factor.confirm'), ['code' => '12345'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTwoFactor());

        $this->post(route('two-factor.confirm'), ['code' => Totp::code($secret, Totp::step())])->assertSessionHas('recovery_codes');
        $this->assertSame('app', $user->fresh()->two_factor_method);
        $this->assertNotSame($secret, DB::table('users')->where('id', $user->id)->value('two_factor_secret'));
        $this->assertArrayNotHasKey('two_factor_secret', $user->fresh()->toArray());

        // The codes show once, and this browser stays signed in.
        $this->get(route('two-factor.settings'))->assertOk()->assertSee('Save your recovery codes now');
        $this->get(route('two-factor.settings'))->assertOk()->assertDontSee('Save your recovery codes now')->assertSee('Recovery codes left: 8');
    }

    public function test_nothing_opens_until_the_app_code_is_entered(): void
    {
        Mail::fake();
        [$user, $secret] = $this->withApp();

        $this->staffLogin($user);
        $this->get(route('admin.dashboard'))->assertRedirect(route('two-factor.challenge'));
        $this->get(route('two-factor.settings'))->assertRedirect(route('two-factor.challenge'));
        $this->getJson(route('notifications.feed'))->assertForbidden()->assertJson(['code' => 'TWO_FACTOR_PENDING']);
        $this->assertSame(0, LoginAudit::where('user_id', $user->id)->count());

        $this->get(route('two-factor.challenge'))->assertOk()->assertSee('authenticator app');
        $this->post(route('two-factor.verify'), ['code' => '000000x'])->assertSessionHasErrors('code');
        $code = $this->nextCode($secret);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasNoErrors()->assertRedirect();
        $this->get(route('admin.profile.edit'))->assertOk();
        $this->assertSame(1, LoginAudit::where('user_id', $user->id)->where('successful', true)->count());

        // The same code cannot be used for another sign-in.
        $this->post(route('admin.logout'));
        $this->staffLogin($user);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->get(route('admin.dashboard'))->assertRedirect(route('two-factor.challenge'));
    }

    public function test_the_website_session_cannot_reach_the_api_before_the_code(): void
    {
        Mail::fake();
        [$user] = $this->withApp(['user_type' => 'participant']);
        $this->post(route('login.attempt'), ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user, 'web');

        $this->withHeader('Referer', config('app.url'))->getJson('/api/v1/participant/profile')
            ->assertForbidden()->assertJson(['code' => 'TWO_FACTOR_PENDING']);
    }

    public function test_email_codes_work_once_and_expire(): void
    {
        Mail::fake();
        $user = $this->user(['user_type' => 'participant']);
        app(TwoFactor::class)->enable($user, 'email', null);
        $this->post(route('login.attempt'), ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->get(route('two-factor.challenge'))->assertOk()->assertDontSee($user->email.'</strong>', false);
        $first = $this->mailedCode();

        $this->post(route('two-factor.resend'))->assertSessionHas('warning');
        $this->travel(11)->minutes();
        $this->post(route('two-factor.verify'), ['code' => $first])->assertSessionHasErrors('code');
        $this->post(route('two-factor.resend'))->assertSessionHas('success');
        $this->post(route('two-factor.verify'), ['code' => $this->mailedCode()])->assertSessionHasNoErrors();
        $this->get(route('two-factor.settings'))->assertOk();
    }

    public function test_recovery_codes_work_once_and_wrong_codes_are_limited(): void
    {
        Mail::fake();
        [$user, $secret, $codes] = $this->withApp();
        $service = app(TwoFactor::class);
        $this->assertTrue($service->verify($user, strtoupper($codes[0])));
        $this->assertFalse($service->verify($user, $codes[0]));
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);

        $this->staffLogin($user);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.verify'), ['code' => 'wrongcode'])->assertSessionHasErrors('code');
        }
        $code = Totp::code($secret, Totp::step() + 1);
        $this->post(route('two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->get(route('admin.dashboard'))->assertRedirect(route('two-factor.challenge'));
    }

    public function test_the_app_gets_no_token_without_the_code(): void
    {
        Mail::fake();
        [$user, $secret] = $this->withApp(['user_type' => 'participant']);
        $login = ['email' => $user->email, 'password' => self::PASSWORD];

        foreach (['/api/v1/auth/login', '/api/v1/participant/login'] as $url) {
            $this->postJson($url, $login)->assertStatus(422)->assertJson(['code' => 'TWO_FACTOR_APP'])->assertJsonMissingPath('token');
            $this->postJson($url, $login + ['code' => 'nope'])->assertStatus(422)->assertJson(['code' => 'TWO_FACTOR_WRONG']);
            $this->postJson($url, $login + ['code' => $this->nextCode($secret)])->assertOk()->assertJsonStructure(['token']);
        }

        $byEmail = $this->user(['user_type' => 'participant']);
        app(TwoFactor::class)->enable($byEmail, 'email', null);
        $login['email'] = $byEmail->email;
        $this->postJson('/api/v1/auth/login', $login)->assertStatus(422)->assertJson(['code' => 'TWO_FACTOR_EMAIL']);
        $this->postJson('/api/v1/auth/login', $login + ['code' => $this->mailedCode()])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_turning_it_off_needs_the_password(): void
    {
        Mail::fake();
        [$user] = $this->withApp();
        $this->actingAs($user)->withSession(['two_factor_user' => $user->id]);
        $this->delete(route('two-factor.destroy'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->delete(route('two-factor.destroy'), ['current_password' => self::PASSWORD])->assertSessionHas('success');
        $this->assertFalse($user->fresh()->hasTwoFactor());
    }

    public function test_an_administrator_can_reset_it_for_someone_locked_out(): void
    {
        Mail::fake();
        $admin = $this->admin();
        [$user] = $this->withApp();
        $user->createToken('phone');
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee('Turn off two-step');
        $this->delete(route('admin.users.two-step.reset', $user))->assertSessionHas('success');
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->assertSame(0, $user->tokens()->count());

        // Not for a Super Administrator, unless you are one.
        $role = Role::firstOrCreate(['slug' => 'user-editor'], ['name' => 'User editor']);
        $role->permissions()->attach(\App\Models\Permission::firstOrCreate(['slug' => 'users.edit'], ['name' => 'Edit users', 'module' => 'users']));
        $editor = $this->user();
        $editor->roles()->attach($role);
        app(TwoFactor::class)->enable($admin, 'email', null);
        $this->actingAs($editor)->delete(route('admin.users.two-step.reset', $admin))->assertForbidden();
        $this->assertTrue($admin->fresh()->hasTwoFactor());
    }

    public function test_every_way_of_signing_in_meets_the_code_page(): void
    {
        Mail::fake();
        [$user] = $this->withApp();
        // Google, Microsoft and "remember me" end in a signed-in session, like this one.
        $this->actingAs($user)->get(route('admin.dashboard'))->assertRedirect(route('two-factor.challenge'));
        $this->get('/')->assertRedirect(route('two-factor.challenge'));
        // Another account's finished second step does not count.
        $this->withSession(['two_factor_user' => $user->id + 1])->get(route('admin.dashboard'))->assertRedirect(route('two-factor.challenge'));
    }

    public function test_opening_the_website_from_the_app_does_not_ask_again(): void
    {
        Mail::fake();
        [$user] = $this->withApp();
        \Illuminate\Support\Facades\Cache::put('mobile-handoff:abc', $user->id, 120);
        $this->get(\Illuminate\Support\Facades\URL::temporarySignedRoute('mobile.handoff', now()->addMinutes(2), ['user' => $user->id, 'nonce' => 'abc', 'to' => '/admin/profile']))->assertRedirect();
        $this->get(route('admin.profile.edit'))->assertOk();
    }
}
