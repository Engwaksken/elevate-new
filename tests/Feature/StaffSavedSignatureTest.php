<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventAttendanceRecord;
use App\Models\EventCertificate;
use App\Models\EventRegistration;
use App\Models\Role;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Models\UserSavedSignature;
use App\Services\ParticipantCertificateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Staff save their signature in My Profile; it is then placed for them in
 * E-Signatures and can be printed on event certificates they choose to sign.
 */
class StaffSavedSignatureTest extends TestCase
{
    use RefreshDatabase;

    private string $png;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();

        $image = imagecreatetruecolor(120, 40);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        imageline($image, 5, 30, 115, 8, imagecolorallocate($image, 11, 31, 77));
        ob_start();
        imagepng($image);
        $this->png = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function staff(string $role = 'administrator', array $attributes = []): User
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now(), ...$attributes]);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => ucfirst($role)]));

        return $user;
    }

    private function saveSignature(User $user): void
    {
        $this->actingAs($user)->put(route('admin.profile.signature'), ['signature' => $this->png, 'confirm' => 1])
            ->assertRedirect(route('admin.profile.edit').'#signature')->assertSessionHasNoErrors();
    }

    public function test_staff_save_replace_and_remove_their_signature_in_my_profile(): void
    {
        $user = $this->staff();

        $this->actingAs($user)->get(route('admin.profile.edit'))->assertOk()
            ->assertSee('My Signature')->assertSee('data-sig-form', false)->assertDontSee('Your saved signature');

        // Needs the confirmation and a real PNG.
        $this->put(route('admin.profile.signature'), ['signature' => $this->png])->assertSessionHasErrors('confirm');
        $this->put(route('admin.profile.signature'), ['signature' => 'data:image/png;base64,'.base64_encode('nope'), 'confirm' => 1])
            ->assertSessionHasErrors('signature');
        $this->assertSame(0, UserSavedSignature::count());

        $this->saveSignature($user);
        $saved = UserSavedSignature::sole();
        Storage::disk('local')->assertExists($saved->image_path);
        $this->get(route('admin.profile.edit'))->assertSee('Your saved signature')->assertSee($this->png, false);

        $this->delete(route('admin.profile.signature.destroy'))->assertRedirect();
        $this->assertSame(0, UserSavedSignature::count());
        Storage::disk('local')->assertMissing($saved->image_path);
    }

    public function test_profile_signature_is_ready_and_selected_when_it_is_your_turn_to_sign(): void
    {
        $sender = $this->staff();
        $approver = $this->staff();
        $this->saveSignature($approver);

        $this->actingAs($sender)->post(route('staff.signatures.store'), [
            'title' => 'Budget',
            'document' => UploadedFile::fake()->createWithContent('b.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n"),
            'approvers' => [$approver->id],
        ])->assertSessionHasNoErrors();

        $this->actingAs($approver)->get(route('staff.signatures.show', SignatureRequest::sole()))->assertOk()
            ->assertSee('data-esign-mode="saved" aria-selected="true"', false)
            ->assertSee('data-esign-saved', false)
            ->assertSee('data-esign-auto-note', false)
            ->assertSee('Change my saved signature');
    }

    public function test_only_the_signer_can_put_their_signature_on_event_certificates(): void
    {
        $director = $this->staff(attributes: ['name' => 'Dr Sarah N.']);
        $colleague = $this->staff();
        $event = Event::create(['title' => 'Career Fair', 'event_type' => 'career_fair', 'starts_at' => now()->subDay(), 'delivery_mode' => 'physical', 'is_published' => true, 'certificate_enabled' => true]);
        $settings = fn (array $data) => $this->post(route('admin.events.evaluation-settings', $event), ['certificate_enabled' => 1, ...$data]);

        // No saved signature yet: can't choose it.
        $this->actingAs($director);
        $settings(['certificate_signature' => 'mine'])->assertSessionHasErrors('certificate_signature');

        $this->saveSignature($director);
        $settings(['certificate_signature' => 'mine', 'certificate_signatory_title' => 'Executive Director'])->assertSessionHasNoErrors();
        $event->refresh();
        $this->assertSame($director->id, $event->certificate_signatory_user_id);
        $this->assertSame('Dr Sarah N.', $event->certificate_signatory_name);

        // A colleague editing the settings keeps it by default, can't swap in someone else, and can remove it.
        $this->actingAs($colleague)->get(route('admin.events.view', $event))->assertOk()->assertSee("Keep Dr Sarah N.'s signature", false);
        $settings(['certificate_signatory_name' => 'Dr Sarah N.'])->assertSessionHasNoErrors();
        $this->assertSame($director->id, $event->fresh()->certificate_signatory_user_id);
        $settings(['certificate_signature' => 'mine'])->assertSessionHasErrors('certificate_signature');
        $this->assertSame($director->id, $event->fresh()->certificate_signatory_user_id);

        // The certificate PDF carries the signature image.
        $attendee = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        $registration = EventRegistration::create(['event_id' => $event->id, 'user_id' => $attendee->id, 'status' => 'registered', 'registered_at' => now()->subDays(2)]);
        EventAttendanceRecord::create(['event_id' => $event->id, 'event_registration_id' => $registration->id, 'user_id' => $attendee->id, 'attendance_status' => 'present', 'check_in_at' => now()->subDay()]);
        $this->actingAs($director)->post(route('admin.events.certificates.send', $event), ['mode' => 'unsent']);
        $certificate = EventCertificate::sole();
        $pdf = fn () => app(ParticipantCertificateService::class)->eventPdfBytes($certificate->fresh());
        $this->assertStringContainsString('/Subtype /Image', $pdf());

        $this->actingAs($colleague);
        $settings(['certificate_signature' => 'none'])->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->certificate_signatory_user_id);
        $this->assertStringNotContainsString('/Subtype /Image', $pdf());
    }
}
