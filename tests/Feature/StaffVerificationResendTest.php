<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\EmailVerificationSender;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class StaffVerificationResendTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        return User::factory()->unverified()->create([
            'user_type' => 'staff', 'status' => 'active', 'password' => Hash::make('TempPass123'),
        ]);
    }

    private function signIn(User $user)
    {
        return $this->post(route('admin.login.attempt'), ['email' => $user->email, 'password' => 'TempPass123']);
    }

    public function test_resend_works_after_the_verify_page_has_been_polling(): void
    {
        Notification::fake();
        $user = $this->staff();
        $this->actingAs($user);

        foreach (range(1, 25) as $i) {
            $this->getJson(route('verification.status'))->assertOk();
        }

        $this->post(route('verification.send'))->assertRedirect()->assertSessionHas('success');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
        $this->get($user->emailVerificationUrl())->assertRedirect(route('admin.dashboard'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_the_resent_email_is_delivered_to_the_mailer(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('success');

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertSame($user->email, $messages[0]->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertStringContainsString('/email/verify/'.$user->id, $messages[0]->getOriginalMessage()->getHtmlBody());
    }

    public function test_unverified_staff_signing_in_are_sent_a_fresh_link_once(): void
    {
        Notification::fake();
        $user = $this->staff();

        $this->signIn($user)->assertRedirect(route('verification.notice'))->assertSessionHas('success');
        $this->post(route('logout'));
        $this->signIn($user)->assertRedirect(route('verification.notice'));

        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_a_mail_server_failure_is_explained(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $user = $this->staff();

        $this->signIn($user)->assertRedirect(route('verification.notice'))
            ->assertSessionHas('error', EmailVerificationSender::FAILED_MESSAGE);
        $this->post(route('verification.send'))->assertRedirect()
            ->assertSessionHas('error', EmailVerificationSender::FAILED_MESSAGE);
    }

    public function test_the_log_mailer_does_not_claim_the_email_was_sent(): void
    {
        config(['mail.default' => 'log']);

        $this->actingAs($this->staff())->post(route('verification.send'))
            ->assertSessionHas('error', EmailVerificationSender::FAILED_MESSAGE);
    }
}
