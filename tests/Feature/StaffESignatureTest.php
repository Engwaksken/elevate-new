<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\SignatureRequest;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserSavedSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaffESignatureTest extends TestCase
{
    use RefreshDatabase;

    /** Smallest PNG the signature check accepts (40×20, transparent). */
    private string $png;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();

        $image = imagecreatetruecolor(40, 20);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ob_start();
        imagepng($image);
        $this->png = 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function staff(array $attributes = []): User
    {
        return User::factory()->create([
            'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now(), ...$attributes,
        ]);
    }

    private function pdf(string $name = 'agreement.pdf', string $body = 'original'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% {$body}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
    }

    private function send(User $sender, array $reviewers, array $approvers, array $extra = []): SignatureRequest
    {
        $this->actingAs($sender)->post(route('staff.signatures.store'), [
            'title' => 'Partnership agreement',
            'document' => $this->pdf(),
            'message' => 'Please check clause 4.',
            'reviewers' => array_map(fn (User $u) => $u->id, $reviewers),
            'approvers' => array_map(fn (User $u) => $u->id, $approvers),
            ...$extra,
        ])->assertRedirect()->assertSessionHasNoErrors();

        return SignatureRequest::query()->latest('id')->firstOrFail();
    }

    private function signAs(User $user, SignatureRequest $request, array $extra = [])
    {
        return $this->actingAs($user)->postJson(route('staff.signatures.sign', $request), [
            'signed_pdf' => $this->pdf('signed.pdf', 'signed by '.$user->id.' '.uniqid()),
            'signature' => $this->png,
            'base_hash' => $request->fresh()->current_hash,
            ...$extra,
        ]);
    }

    public function test_page_is_in_my_work_for_staff(): void
    {
        $this->actingAs($this->staff())->get(route('staff.signatures.index'))
            ->assertOk()
            ->assertSee('E-Signatures')
            ->assertSee('Request signatures');
    }

    public function test_sending_notifies_and_emails_only_the_first_person_in_order(): void
    {
        $sender = $this->staff();
        $reviewer = $this->staff();
        $approver = $this->staff();

        $request = $this->send($sender, [$reviewer], [$approver]);

        $this->assertSame('in_progress', $request->status);
        $this->assertMatchesRegularExpression('/^ES-\d{4}-\d{5}$/', $request->reference);
        $this->assertSame(['reviewer', 'approver'], $request->recipients->pluck('role')->all());
        $this->assertSame(['pending', 'waiting'], $request->recipients->pluck('status')->all());
        Storage::disk('local')->assertExists($request->current_path);

        $this->assertDatabaseHas('user_notifications', ['user_id' => $reviewer->id, 'type' => 'esign']);
        $this->assertDatabaseMissing('user_notifications', ['user_id' => $approver->id]);
        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($reviewer->email)
            && str_contains($mail->subjectLine, 'review'));
        Mail::assertNotSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($approver->email));
    }

    public function test_full_flow_reviewer_then_approver_completes_and_notifies_everyone(): void
    {
        $sender = $this->staff();
        $reviewer = $this->staff();
        $approver = $this->staff();
        $request = $this->send($sender, [$reviewer], [$approver]);

        // The approver cannot jump the queue.
        $this->signAs($approver, $request)->assertStatus(422);

        $this->signAs($reviewer, $request, ['comment' => 'Looks good'])->assertOk()->assertJsonStructure(['redirect']);
        $request->refresh();
        $this->assertSame(2, $request->current_version);
        $this->assertSame('signed', $request->recipients[0]->status);
        $this->assertSame('pending', $request->recipients[1]->status);
        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($approver->email)
            && str_contains($mail->subjectLine, 'approve'));
        $this->assertDatabaseHas('user_notifications', ['user_id' => $sender->id, 'type' => 'esign']);

        $this->signAs($approver, $request)->assertOk();
        $request->refresh();
        $this->assertSame('completed', $request->status);
        $this->assertNotNull($request->completed_at);
        $this->assertSame(3, $request->versions()->count());
        $this->assertSame(hash('sha256', Storage::disk('local')->get($request->current_path)), $request->current_hash);

        foreach ([$sender, $reviewer, $approver] as $person) {
            $this->assertTrue(UserNotification::where('user_id', $person->id)->where('title', 'like', '%fully signed%')->exists());
        }

        $this->actingAs($sender)->get(route('staff.signatures.download', $request))->assertOk();
        $this->actingAs($reviewer)->get(route('staff.signatures.show', $request))
            ->assertOk()->assertSee('Everyone has signed.')->assertDontSee('Certificate</a>', false);
        $this->get(route('staff.signatures.show', $request).'/certificate')->assertNotFound();
    }

    public function test_authoriser_signs_last_and_each_person_gets_the_boxes_the_sender_marked(): void
    {
        $sender = $this->staff();
        [$reviewer, $approver, $authoriser] = [$this->staff(), $this->staff(), $this->staff()];
        $box = fn (User $u, int $page, float $x) => ['user_id' => $u->id, 'page' => $page, 'x' => $x, 'y' => 0.8, 'w' => 0.3, 'h' => 0.08];

        $request = $this->send($sender, [$reviewer], [$approver], [
            'authorisers' => [$authoriser->id],
            // The last box would run off the page, and is pulled back inside it.
            'placements' => json_encode([$box($reviewer, 1, 0.1), $box($authoriser, 2, 0.1), $box($authoriser, 3, 0.9)]),
        ]);

        [$first, $second, $third] = $request->recipients->all();
        $this->assertSame(['reviewer', 'approver', 'authoriser'], $request->recipients->pluck('role')->all());
        $this->assertSame([1], array_column($first->signature_fields, 'page'));
        $this->assertNull($second->signature_fields);
        $this->assertSame([2, 3], array_column($third->signature_fields, 'page'));
        $this->assertEqualsWithDelta(0.7, $third->signature_fields[1]['x'], 0.0001);

        // The reviewer signs in their own box and sees the authoriser's outlined.
        $page = $this->actingAs($reviewer)->get(route('staff.signatures.show', $request))->assertOk()
            ->assertSee('Show me where I sign')->assertDontSee('data-esign-tool="signature"', false)->assertSee('data-esign-tool="date"', false);
        $this->assertCount(1, $page->viewData('myFields'));
        $this->assertSame(['Authoriser', 'Authoriser'], array_column($page->viewData('otherFields'), 'role'));
        $this->signAs($reviewer, $request)->assertOk();

        // No box for the approver: they choose where to sign.
        $this->actingAs($approver)->get(route('staff.signatures.show', $request))->assertOk()->assertSee('data-esign-tool="signature"', false);
        $this->signAs($approver, $request)->assertOk();

        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($authoriser->email) && str_contains($mail->subjectLine, 'authorise'));
        $this->actingAs($authoriser)->get(route('staff.signatures.show', $request))->assertOk()->assertSee('your turn to authorise', false);
        $this->signAs($authoriser, $request)->assertOk();
        $this->assertSame('completed', $request->fresh()->status);
    }

    public function test_bad_signature_boxes_and_double_roles_are_refused(): void
    {
        $sender = $this->staff();
        $approver = $this->staff();
        $post = fn (array $data) => $this->actingAs($sender)->post(route('staff.signatures.store'), [
            'title' => 'Doc', 'document' => $this->pdf(), 'approvers' => [$approver->id], ...$data,
        ]);

        $post(['placements' => 'not json'])->assertSessionHasErrors('placements');
        $post(['placements' => json_encode([['user_id' => $approver->id, 'page' => 1, 'x' => 4, 'y' => 0, 'w' => 0.2, 'h' => 0.1]])])
            ->assertSessionHasErrors('placements.0.x');
        $post(['authorisers' => [$approver->id]])->assertSessionHasErrors('authorisers');
        $this->assertSame(0, SignatureRequest::count());
    }

    public function test_sender_can_sign_first(): void
    {
        $sender = $this->staff();
        $approver = $this->staff();
        $request = $this->send($sender, [], [$approver], ['sign_myself' => '1']);

        $this->assertSame([$sender->id, $approver->id], $request->recipients->pluck('user_id')->all());
        $this->assertSame('signer', $request->recipients[0]->role);
        Mail::assertNotSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($approver->email));

        $this->signAs($sender, $request, ['remember' => '1'])->assertOk();
        $this->assertTrue(UserSavedSignature::where('user_id', $sender->id)->exists());
        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($approver->email));
    }

    public function test_signing_a_stale_version_is_refused(): void
    {
        $sender = $this->staff();
        $reviewer = $this->staff();
        $request = $this->send($sender, [$reviewer], []);

        $this->signAs($reviewer, $request, ['base_hash' => str_repeat('a', 64)])
            ->assertStatus(422)->assertJsonValidationErrors('signed_pdf');
        $this->assertSame(1, $request->fresh()->current_version);
    }

    public function test_non_pdf_uploads_and_bad_signatures_are_refused(): void
    {
        $sender = $this->staff();
        $reviewer = $this->staff();
        $request = $this->send($sender, [$reviewer], []);

        $this->actingAs($reviewer)->postJson(route('staff.signatures.sign', $request), [
            'signed_pdf' => UploadedFile::fake()->createWithContent('x.pdf', 'not a pdf'),
            'signature' => $this->png,
            'base_hash' => $request->current_hash,
        ])->assertStatus(422);

        $this->signAs($reviewer, $request, ['signature' => 'data:image/png;base64,'.base64_encode('nope')])
            ->assertStatus(422)->assertJsonValidationErrors('signature');
    }

    public function test_reviewer_returning_for_changes_stops_the_request_and_tells_the_sender(): void
    {
        $sender = $this->staff();
        $reviewer = $this->staff();
        $approver = $this->staff();
        $request = $this->send($sender, [$reviewer], [$approver]);

        $this->actingAs($reviewer)->post(route('staff.signatures.decline', $request), ['reason' => 'Clause 4 is wrong'])
            ->assertRedirect()->assertSessionHasNoErrors();

        $request->refresh();
        $this->assertSame('declined', $request->status);
        $this->assertSame(['declined', 'skipped'], $request->recipients->pluck('status')->all());
        $this->assertTrue(UserNotification::where('user_id', $sender->id)->where('message', 'like', '%Clause 4 is wrong%')->exists());
        $this->signAs($approver, $request)->assertStatus(422);
    }

    public function test_sender_can_remind_once_an_hour_and_cancel(): void
    {
        $sender = $this->staff();
        $reviewer = $this->staff();
        $request = $this->send($sender, [$reviewer], []);
        Mail::fake();

        $this->actingAs($sender)->post(route('staff.signatures.remind', $request))->assertSessionHasNoErrors();
        Mail::assertSent(SystemMail::class, fn (SystemMail $mail) => $mail->hasTo($reviewer->email) && str_contains($mail->subjectLine, 'Reminder'));
        $this->actingAs($sender)->post(route('staff.signatures.remind', $request))->assertSessionHasErrors('request');

        $this->actingAs($reviewer)->post(route('staff.signatures.cancel', $request))->assertForbidden();
        $this->actingAs($sender)->post(route('staff.signatures.cancel', $request), ['reason' => 'Wrong file'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $request->fresh()->status);
        $this->assertTrue(UserNotification::where('user_id', $reviewer->id)->where('title', 'like', '%cancelled%')->exists());
    }

    public function test_only_people_on_the_request_can_open_it(): void
    {
        $sender = $this->staff();
        $reviewer = $this->staff();
        $request = $this->send($sender, [$reviewer], []);
        $outsider = $this->staff();

        $this->actingAs($outsider)->get(route('staff.signatures.show', $request))->assertForbidden();
        $this->actingAs($outsider)->get(route('staff.signatures.document', $request))->assertForbidden();
        $this->actingAs($outsider)->get(route('staff.signatures.download', $request))->assertForbidden();

        $this->actingAs($reviewer)->get(route('staff.signatures.show', $request))
            ->assertOk()->assertSee('your turn to review', false);
        $this->assertSame(base64_encode(Storage::disk('local')->get($request->current_path)),
            $this->actingAs($reviewer)->get(route('staff.signatures.document', $request))->assertOk()->getContent());
        $this->assertDatabaseHas('signature_request_events', ['signature_request_id' => $request->id, 'action' => 'viewed']);
    }

    public function test_recipients_must_be_other_active_staff(): void
    {
        $sender = $this->staff();
        $participant = User::factory()->create(['user_type' => 'participant', 'status' => 'active', 'email_verified_at' => now()]);
        $both = $this->staff();

        $post = fn (array $data) => $this->actingAs($sender)->post(route('staff.signatures.store'), [
            'title' => 'Doc', 'document' => $this->pdf(), ...$data,
        ]);

        $post(['approvers' => [$participant->id]])->assertSessionHasErrors('approvers');
        $post(['reviewers' => [$sender->id]])->assertSessionHasErrors('reviewers');
        $post(['reviewers' => [$both->id], 'approvers' => [$both->id]])->assertSessionHasErrors('approvers');
        $post([])->assertSessionHasErrors('approvers');
        $this->assertSame(0, SignatureRequest::count());
    }

    public function test_waiting_list_shows_requests_for_my_signature(): void
    {
        $sender = $this->staff();
        $reviewer = $this->staff();
        $this->send($sender, [$reviewer], []);

        $this->actingAs($reviewer)->get(route('staff.signatures.index'))
            ->assertOk()->assertSee('Partnership agreement')->assertSee('Your turn to review');
    }
}
