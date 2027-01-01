<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParticipantLoginSeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_cannot_use_participant_login(): void
    {
        $user=User::factory()->create([
            'email'=>'staff@example.com',
            'user_type'=>'staff',
            'status'=>'active',
            'password'=>bcrypt('Password123'),
        ]);

        $response=$this->post('/login',[
            'email'=>$user->email,
            'password'=>'Password123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_staff_can_find_their_sign_in_page_without_knowing_its_address(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('href="'.route('admin.login').'" class="eh-login-create"', false)->assertSee('Staff: sign in');
        $this->get(route('admin.login'))->assertOk()->assertSee('href="'.route('login').'"', false);
    }
}
