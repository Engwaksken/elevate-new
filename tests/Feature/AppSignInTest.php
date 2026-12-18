<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** A password that works on the website works in the app too. */
class AppSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The project has no personal_access_tokens migration of its own; use Sanctum's.
        if (! \Illuminate\Support\Facades\Schema::hasTable('personal_access_tokens')) {
            (include base_path('vendor/laravel/sanctum/database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php'))->up();
        }
    }

    private function user(array $attributes): User
    {
        return User::factory()->create($attributes + ['password' => Hash::make('Secret-pass1'), 'email_verified_at' => now()]);
    }

    private function login(string $endpoint, string $email, string $password = 'Secret-pass1')
    {
        return $this->postJson("/api/v1/{$endpoint}", ['email' => $email, 'password' => $password, 'device_name' => 'test']);
    }

    public function test_a_newly_registered_participant_can_sign_in_on_both_app_endpoints(): void
    {
        $first = $this->user(['email' => 'new@example.com', 'user_type' => 'participant', 'status' => 'pending']);
        $this->login('auth/login', 'New@Example.com ')->assertOk()->assertJsonPath('audience', 'participant');
        $this->assertSame('active', $first->refresh()->status);

        $second = $this->user(['email' => 'old-app@example.com', 'user_type' => 'participant', 'status' => 'pending']);
        $this->login('participant/login', 'old-app@example.com')->assertOk()->assertJsonStructure(['token']);
        $this->assertSame('active', $second->refresh()->status);
    }

    public function test_an_imported_learner_without_an_account_type_is_repaired(): void
    {
        $user = $this->user(['email' => 'imported@example.com', 'user_type' => '', 'status' => 'active']);
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'student'], ['name' => 'Student']));
        $this->login('auth/login', 'imported@example.com')->assertOk()->assertJsonPath('audience', 'participant');
        $this->assertSame('participant', $user->refresh()->user_type);
    }

    public function test_wrong_passwords_and_pending_staff_or_suspended_accounts_are_still_refused(): void
    {
        $this->user(['email' => 'p@example.com', 'user_type' => 'participant', 'status' => 'pending']);
        $this->login('auth/login', 'p@example.com', 'wrong')->assertStatus(422)->assertJsonPath('errors.email.0', 'Invalid email or password.');
        $this->assertSame('pending', User::where('email', 'p@example.com')->value('status'));

        $this->user(['email' => 'staff@example.com', 'user_type' => 'staff', 'status' => 'pending']);
        $this->login('auth/login', 'staff@example.com')->assertStatus(422)->assertJsonPath('errors.email.0', 'Your account is still awaiting approval.');

        $this->user(['email' => 'gone@example.com', 'user_type' => 'participant', 'status' => 'suspended']);
        $this->login('auth/login', 'gone@example.com')->assertStatus(422);
        $this->login('participant/login', 'gone@example.com')->assertStatus(422);
    }
}
