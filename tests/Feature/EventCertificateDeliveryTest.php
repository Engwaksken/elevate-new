<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\CertificateTemplate;
use App\Models\Event;
use App\Models\EventAttendanceRecord;
use App\Models\EventCertificate;
use App\Models\EventRegistration;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Event appreciation certificates: template upload, sending to attendees by
 * email (PDF attached), who may do it, and download statistics.
 */
class EventCertificateDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;
    private User $admin;
    private User $attendee;
    private User $absent;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('public');

        $this->admin = $this->staff('administrator');
        $this->event = Event::create(['title' => 'Career Fair', 'event_type' => 'career_fair', 'starts_at' => now()->subDay(), 'delivery_mode' => 'physical', 'is_published' => true]);
        $this->attendee = $this->participant('Amina');
        $this->absent = $this->participant('Grace');
        $this->attend($this->attendee, 'present');
        $this->attend($this->absent, 'absent');
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => ucfirst($role)]));

        return $user;
    }

    private function participant(string $name): User
    {
        return User::factory()->create(['name' => $name, 'user_type' => 'participant', 'status' => 'active']);
    }

    private function attend(User $user, string $status): void
    {
        $registration = EventRegistration::create(['event_id' => $this->event->id, 'user_id' => $user->id, 'status' => 'registered', 'registered_at' => now()->subDays(2)]);
        EventAttendanceRecord::create(['event_id' => $this->event->id, 'event_registration_id' => $registration->id, 'user_id' => $user->id, 'attendance_status' => $status, 'check_in_at' => now()->subDay()]);
    }

    public function test_admin_sends_certificates_to_attendees_only_by_email_with_the_pdf(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.events.view', $this->event))
            ->assertOk()
            ->assertSee('Send certificates to attendees')
            ->assertSee('Amina')
            ->assertViewHas('certificateStats', fn ($s) => $s['attended'] === 1 && $s['pending'] === 1);

        $this->actingAs($this->admin)
            ->post(route('admin.events.certificates.send', $this->event), ['mode' => 'unsent'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $certificate = EventCertificate::where('event_id', $this->event->id)->sole();
        $this->assertSame($this->attendee->id, (int) $certificate->user_id);
        $this->assertSame((int) $this->admin->id, (int) $certificate->issued_by);
        $this->assertSame('sent', $certificate->email_status);
        $this->assertSame(1, $certificate->send_count);
        $this->assertNotNull($certificate->sent_at);

        Mail::assertSent(SystemMail::class, function (SystemMail $mail) {
            return $mail->hasTo($this->attendee->email)
                && count($mail->files) === 1
                && str_starts_with($mail->files[0]['data'], '%PDF')
                && str_contains((string) $mail->actionUrl, 'signature=');
        });
        Mail::assertSentCount(1);
        $this->assertTrue(UserNotification::where('user_id', $this->attendee->id)->where('type', 'event_certificate')->exists());

        // Selecting someone who did not attend sends nothing.
        $this->actingAs($this->admin)
            ->post(route('admin.events.certificates.send', $this->event), ['mode' => 'selected', 'user_ids' => [$this->absent->id]])
            ->assertSessionHas('success');
        $this->assertSame(1, EventCertificate::count());
        Mail::assertSentCount(1);
    }

    public function test_downloads_are_counted_from_the_email_link_and_my_certificates(): void
    {
        $this->actingAs($this->admin)->post(route('admin.events.certificates.send', $this->event), ['mode' => 'unsent']);
        $certificate = EventCertificate::sole();

        // Email link works without signing in, only with a valid signature.
        auth()->logout();
        $this->get(route('events.certificates.download', $certificate))->assertForbidden();
        $this->get(URL::temporarySignedRoute('events.certificates.download', now()->addDay(), ['certificate' => $certificate->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($this->attendee)
            ->get(route('certificates.file.download', ['type' => 'event', 'id' => $certificate->id]))
            ->assertOk();

        $certificate->refresh();
        $this->assertSame(2, $certificate->download_count);
        $this->assertNotNull($certificate->first_downloaded_at);

        $stats = $this->actingAs($this->admin)->get(route('admin.events.view', $this->event))->viewData('certificateStats');
        $this->assertSame(1, $stats['downloaded']);
        $this->assertSame(2, $stats['downloads']);
        $this->assertEquals(100.0, $stats['download_rate']);

        $this->actingAs($this->admin)
            ->get(route('admin.events.meal-report', ['from' => now()->subWeek()->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->first()['certificates_downloaded'] === 1);
    }

    public function test_assigned_staff_upload_the_template_and_send_but_other_staff_cannot(): void
    {
        $assigned = $this->staff('programme-officer');
        $other = $this->staff('programme-officer');

        // Not assigned yet: no tab and no access.
        $this->actingAs($assigned)->get(route('admin.events.view', $this->event))->assertOk()->assertDontSee('Send certificates to attendees');
        $this->actingAs($assigned)->post(route('admin.events.certificates.send', $this->event), ['mode' => 'unsent'])->assertForbidden();

        // Only admins assign staff.
        $this->actingAs($assigned)->put(route('admin.events.certificates.staff', $this->event), ['staff_ids' => [$assigned->id]])->assertForbidden();
        $this->actingAs($this->admin)->put(route('admin.events.certificates.staff', $this->event), ['staff_ids' => [$assigned->id, $this->attendee->id]])->assertRedirect();
        $this->assertSame([$assigned->id], $this->event->staff()->pluck('users.id')->map(fn ($id) => (int) $id)->all());

        $this->actingAs($assigned)
            ->post(route('admin.events.certificates.template.store', $this->event), [
                'orientation' => 'landscape',
                'background' => UploadedFile::fake()->image('certificate.png', 1200, 850),
            ])
            ->assertSessionHas('success');

        $template = CertificateTemplate::where('event_id', $this->event->id)->sole();
        $this->assertTrue($template->is_active);
        $this->assertSame('event', $template->context_type);
        Storage::disk('public')->assertExists($template->background_path);
        $this->assertSame($template->id, CertificateTemplate::resolveFor(null, $this->event->id)?->id);

        $this->actingAs($assigned)->get(route('admin.events.certificates.preview', $this->event))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($assigned)->post(route('admin.events.certificates.send', $this->event), ['mode' => 'unsent'])->assertSessionHas('success');
        Mail::assertSentCount(1);

        $this->actingAs($other)->post(route('admin.events.certificates.template.store', $this->event), [
            'orientation' => 'landscape',
            'background' => UploadedFile::fake()->image('other.png'),
        ])->assertForbidden();
        $this->actingAs($other)->delete(route('admin.events.certificates.template.destroy', [$this->event, $template]))->assertForbidden();

        $this->actingAs($assigned)->delete(route('admin.events.certificates.template.destroy', [$this->event, $template]))->assertSessionHas('success');
        $this->assertModelMissing($template);
    }

    public function test_attendee_without_email_gets_the_certificate_in_app(): void
    {
        $this->attendee->forceFill(['email' => ''])->saveQuietly();

        $this->actingAs($this->admin)->post(route('admin.events.certificates.send', $this->event), ['mode' => 'selected', 'user_ids' => [$this->attendee->id]]);

        $this->assertSame('no_email', EventCertificate::sole()->email_status);
        Mail::assertNothingSent();
        $this->assertTrue(UserNotification::where('user_id', $this->attendee->id)->where('type', 'event_certificate')->exists());
    }
}
