<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminUserTemporaryPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']));
        $this->actingAs($admin);
    }

    private function create(array $overrides = [])
    {
        return $this->post(route('admin.users.store'), $overrides + [
            'name' => 'Amina Otieno',
            'email' => 'amina@example.org',
            'user_type' => 'participant',
            'status' => 'active',
        ]);
    }

    private function mailedPassword(): string
    {
        $password = null;
        Mail::assertSent(SystemMail::class, function (SystemMail $mail) use (&$password) {
            foreach ($mail->lines as $line) {
                if (str_starts_with($line, 'Temporary password: ')) {
                    $password = substr($line, strlen('Temporary password: '));
                }
            }

            return $mail->hasTo('amina@example.org');
        });

        return (string) $password;
    }

    public function test_blank_password_generates_a_temporary_password_that_is_emailed_and_works(): void
    {
        Mail::fake();

        $this->create()->assertRedirect(route('admin.users.index'))->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'temporary password were emailed'));

        $password = $this->mailedPassword();
        $this->assertMatchesRegularExpression('/^(?=.*[A-Z])(?=.*[a-z])(?=.*\d).{12}$/', $password);
        $this->assertTrue(Hash::check($password, User::where('email', 'amina@example.org')->value('password')));
    }

    public function test_password_entered_by_the_admin_is_sent_as_the_temporary_password(): void
    {
        Mail::fake();

        $this->create(['password' => 'ChosenPass123', 'password_confirmation' => 'ChosenPass123'])->assertSessionHasNoErrors();

        $this->assertSame('ChosenPass123', $this->mailedPassword());
    }

    public function test_when_the_email_fails_the_admin_sees_the_generated_password(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('Connection refused'));

        $this->create()->assertSessionHas('error', fn ($m) => str_contains($m, 'could not be sent') && str_contains($m, 'temporary password: '));

        $shown = substr(session('error'), strrpos(session('error'), ': ') + 2);
        $this->assertTrue(Hash::check($shown, User::where('email', 'amina@example.org')->value('password')));
    }

    public function test_add_user_modal_makes_the_password_optional(): void
    {
        $this->get(route('admin.users.index'))->assertOk()
            ->assertSee('Leave blank to generate')
            ->assertSee('temporary password', false);
    }
}
