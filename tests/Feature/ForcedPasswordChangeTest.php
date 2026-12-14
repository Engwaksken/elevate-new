<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ForcedPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    private function participant(bool $mustChange = true): User
    {
        return User::factory()->create([
            'user_type' => 'participant', 'status' => 'active',
            'password' => Hash::make('TempPass123'), 'must_change_password' => $mustChange,
        ]);
    }

    public function test_admin_created_users_must_change_their_password(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']));

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'New Person', 'email' => 'new@example.org', 'user_type' => 'participant', 'status' => 'active',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(User::where('email', 'new@example.org')->first()->must_change_password);
    }

    public function test_pages_redirect_to_the_change_screen_and_return_afterwards(): void
    {
        $user = $this->participant();

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('password.change'));
        $this->get(route('password.change'))->assertOk()->assertSee('Change your password')->assertSee('Sign out instead');

        $this->post(route('password.change.update'), ['password' => 'MyOwnPass456', 'password_confirmation' => 'MyOwnPass456'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('MyOwnPass456', $user->password));
        $this->get(route('password.change'))->assertRedirect(route('dashboard'));
    }

    public function test_new_password_must_differ_from_the_temporary_one_and_be_strong(): void
    {
        $this->actingAs($this->participant());

        $this->post(route('password.change.update'), ['password' => 'TempPass123', 'password_confirmation' => 'TempPass123'])
            ->assertSessionHasErrors('password');
        $this->post(route('password.change.update'), ['password' => 'weak', 'password_confirmation' => 'weak'])
            ->assertSessionHasErrors('password');
    }

    public function test_json_requests_get_a_clear_error_and_logout_still_works(): void
    {
        $this->actingAs($this->participant());

        $this->getJson(route('dashboard'))->assertStatus(403)->assertJson(['code' => 'PASSWORD_CHANGE_REQUIRED']);
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_users_without_the_flag_are_not_affected(): void
    {
        $this->actingAs($this->participant(false))->get(route('dashboard'))->assertOk();
    }

    public function test_changing_the_password_elsewhere_clears_the_flag(): void
    {
        $user = $this->participant();
        $user->forceFill(['password' => Hash::make('ResetPass789')])->save();

        $this->assertFalse($user->fresh()->must_change_password);
    }
}
