<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Verification links never end on an error or "expired" page: expired, reused
 * and other-account links land somewhere that explains what happened.
 */
class EmailVerificationLinkEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    private function link(User $user, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
            'id' => $user->id,
            'hash' => sha1($user->getEmailForVerification()),
        ]);
    }

    public function test_clicking_the_link_again_after_it_expired_says_already_verified(): void
    {
        $user = User::factory()->unverified()->create(['user_type' => 'participant']);
        $link = $this->link($user);

        $this->get($link)->assertRedirect(route('login'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());

        $this->travel(2)->hours();
        $this->get($link)->assertRedirect(route('login'))
            ->assertSessionHas('success', 'Your email is already verified. You can sign in.');
    }

    public function test_an_expired_link_for_an_unverified_account_explains_how_to_get_a_new_one(): void
    {
        $user = User::factory()->unverified()->create(['user_type' => 'participant', 'status' => 'pending']);
        $link = $this->link($user);
        $this->travel(2)->hours();

        $this->get($link)->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        // Signed in as that participant: back to the verify page with a resend button.
        $this->actingAs($user)->get($link)->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get(route('verification.notice'))->assertOk()->assertSee('expired');
    }

    public function test_a_tampered_link_does_not_verify(): void
    {
        $user = User::factory()->unverified()->create(['user_type' => 'participant']);

        $this->get($this->link($user).'x')->assertRedirect(route('login'))->assertSessionHas('error');
        $this->get(route('verification.verify', ['id' => $user->id, 'hash' => sha1('someone@else.test')]))
            ->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_someone_else_signed_in_is_not_signed_out(): void
    {
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'administrator'], ['name' => 'Administrator']));
        $newcomer = User::factory()->unverified()->create(['user_type' => 'staff', 'name' => 'New Staff']);

        $this->actingAs($admin)->get($this->link($newcomer))
            ->assertRedirect()->assertSessionHas('success');

        $this->assertTrue($newcomer->fresh()->hasVerifiedEmail());
        $this->assertAuthenticatedAs($admin);
    }
}
