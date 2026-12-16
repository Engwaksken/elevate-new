<?php

namespace App\Services;

use App\Models\SignatureRequest;
use App\Models\SignatureRequestEvent;
use App\Models\SignatureRequestRecipient;
use App\Models\SignatureRequestVersion;
use App\Models\User;
use App\Models\UserSavedSignature;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * E-signature workflow, Acrobat "Request e-signatures" style.
 *
 * The sender uploads a PDF, lists reviewers, approvers and authorisers, and
 * can mark where each of them signs. People sign one at a time: the sender
 * first (if they sign too), then reviewers, approvers and authorisers, in the
 * order given. Signatures go in the boxes the sender marked, or wherever the
 * person puts them if there are none. The PDF is stamped in the browser; the signed file is stored as a new version with its
 * SHA-256 fingerprint, so the activity trail shows exactly which file each
 * person signed. Whoever's turn it is gets an in-app notification, a phone
 * push and an email.
 */
class SignatureRequestService
{
    public const DISK = 'local';

    public const MAX_PDF_KB = 20480;

    /** Hours between reminders the sender can send. */
    public const REMINDER_GAP_HOURS = 1;

    private const NOTIFICATION_TYPE = 'esign';

    public function __construct(
        private readonly NotificationDispatcher $notifier,
        private readonly AuditService $audit,
    ) {
    }

    /** Active staff who can be asked to review, approve or authorise. */
    public static function eligibleRecipients(): Collection
    {
        return User::query()
            ->where('user_type', 'staff')
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    /**
     * @param  array{title:string,message?:?string,due_date?:?string,sign_myself?:bool,reviewers?:list<int|string>,approvers?:list<int|string>,authorisers?:list<int|string>,placements?:?list<array{user_id:int,page:int,x:float,y:float,w:float,h:float}>}  $data
     */
    public function create(User $sender, UploadedFile $file, array $data): SignatureRequest
    {
        $steps = $this->steps($sender, $data);
        $fields = $this->signatureFields($data['placements'] ?? []);
        $bytes = (string) file_get_contents($file->getRealPath());
        $this->assertPdf($bytes, 'document');

        $request = DB::transaction(function () use ($sender, $file, $data, $steps, $fields, $bytes) {
            $hash = hash('sha256', $bytes);
            $request = SignatureRequest::create([
                'reference' => 'TMP-'.bin2hex(random_bytes(8)),
                'title' => $data['title'],
                'message' => $data['message'] ?? null,
                'sender_id' => $sender->id,
                'status' => 'in_progress',
                'original_name' => mb_substr($file->getClientOriginalName() ?: 'document.pdf', 0, 255),
                'original_path' => '',
                'original_hash' => $hash,
                'current_path' => '',
                'current_hash' => $hash,
                'current_version' => 1,
                'due_date' => $data['due_date'] ?? null,
            ]);

            $path = $this->storeVersion($request, 1, $bytes, $sender);
            $request->forceFill([
                'reference' => sprintf('ES-%s-%05d', now()->format('Y'), $request->id),
                'original_path' => $path,
                'current_path' => $path,
            ])->save();

            foreach ($steps as $position => [$userId, $role]) {
                $request->recipients()->create([
                    'user_id' => $userId,
                    'role' => $role,
                    'position' => $position + 1,
                    'signature_fields' => $fields[$userId] ?? null,
                    'status' => 'waiting',
                ]);
            }

            $this->event($request, $sender, 'created', 'Created the request and uploaded "'.$request->original_name.'"', $hash);

            return $request;
        });

        $this->audit->log('esign', 'created', $request, [], ['reference' => $request->reference, 'recipients' => count($steps)]);
        $this->activateNext($request->fresh('recipients.user'), $sender);

        return $request->fresh(['recipients.user', 'sender']);
    }

    /**
     * Saves a signature: the PDF the signer's browser stamped, and the
     * signature image they used.
     */
    public function sign(
        SignatureRequest $request,
        User $user,
        UploadedFile $signedPdf,
        string $signatureDataUrl,
        string $baseHash,
        bool $remember = false,
        ?string $comment = null,
    ): SignatureRequest {
        $bytes = (string) file_get_contents($signedPdf->getRealPath());
        $this->assertPdf($bytes, 'signed_pdf');
        $png = $this->decodeSignature($signatureDataUrl);

        $recipient = DB::transaction(function () use ($request, $user, $bytes, $png, $baseHash, $comment) {
            $locked = SignatureRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $recipient = $this->currentRecipientFor($locked, $user);

            if (! hash_equals($locked->current_hash, $baseHash)) {
                throw ValidationException::withMessages([
                    'signed_pdf' => 'This document changed while you had it open. Reload the page and sign the latest version.',
                ]);
            }

            $version = $locked->current_version + 1;
            $path = $this->storeVersion($locked, $version, $bytes, $user);
            $hash = hash('sha256', $bytes);

            $signaturePath = 'esign/'.$locked->id.'/signatures/'.$recipient->id.'.png';
            Storage::disk(self::DISK)->put($signaturePath, $png);

            $locked->forceFill([
                'current_path' => $path,
                'current_hash' => $hash,
                'current_version' => $version,
            ])->save();

            $recipient->forceFill([
                'status' => 'signed',
                'acted_at' => now(),
                'viewed_at' => $recipient->viewed_at ?? now(),
                'comment' => filled($comment) ? $comment : null,
                'signature_path' => $signaturePath,
                'signed_version' => $version,
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 512),
            ])->save();

            $this->event($locked, $user, 'signed', $recipient->actionLabel().' and signed as '.strtolower($recipient->roleLabel()).' (version '.$version.')', $hash);

            return $recipient;
        });

        if ($remember) {
            $this->saveSignature($user, $png);
        }

        $request = $request->fresh(['recipients.user', 'sender']);
        $this->audit->log('esign', 'signed', $request, [], ['reference' => $request->reference, 'role' => $recipient->role]);

        if ((int) $request->sender_id !== (int) $user->id) {
            $this->notify(
                $request->sender,
                $request,
                $user->name.' '.strtolower($recipient->actionLabel()).' "'.$request->title.'"',
                $user->name.' signed '.$request->reference.' as '.strtolower($recipient->roleLabel()).'.'
                    .(filled($comment) ? ' Comment: '.$comment : ''),
            );
        }

        $this->activateNext($request, $user);

        return $request->fresh(['recipients.user', 'sender']);
    }

    public function decline(SignatureRequest $request, User $user, string $reason): SignatureRequest
    {
        $recipient = DB::transaction(function () use ($request, $user, $reason) {
            $locked = SignatureRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $recipient = $this->currentRecipientFor($locked, $user);

            $recipient->forceFill([
                'status' => 'declined',
                'acted_at' => now(),
                'comment' => $reason,
                'ip_address' => request()->ip(),
                'user_agent' => mb_substr((string) request()->userAgent(), 0, 512),
            ])->save();

            $locked->recipients()->where('status', 'waiting')->update(['status' => 'skipped']);
            $locked->forceFill(['status' => 'declined', 'closed_at' => now()])->save();

            $verb = $recipient->role === 'reviewer' ? 'Returned the document for changes' : 'Declined to sign';
            $this->event($locked, $user, 'declined', $verb.': '.$reason, $locked->current_hash);

            return $recipient;
        });

        $request = $request->fresh(['recipients.user', 'sender']);
        $this->audit->log('esign', 'declined', $request, [], ['reference' => $request->reference, 'role' => $recipient->role]);

        $title = $recipient->role === 'reviewer'
            ? $user->name.' returned "'.$request->title.'" for changes'
            : $user->name.' declined to sign "'.$request->title.'"';
        $message = $request->reference.' has stopped. Reason: '.$reason;

        foreach ($this->peopleToUpdate($request, $user) as $person) {
            $this->notify($person, $request, $title, $message);
        }

        return $request;
    }

    public function cancel(SignatureRequest $request, User $sender, ?string $reason = null): SignatureRequest
    {
        abort_unless((int) $request->sender_id === (int) $sender->id, 403);

        DB::transaction(function () use ($request, $sender, $reason) {
            $locked = SignatureRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['request' => 'This request is already closed.']);
            }

            $locked->recipients()->whereIn('status', ['waiting', 'pending'])->update(['status' => 'skipped']);
            $locked->forceFill(['status' => 'cancelled', 'closed_at' => now()])->save();
            $this->event($locked, $sender, 'cancelled', 'Cancelled the request'.(filled($reason) ? ': '.$reason : ''), $locked->current_hash);
        });

        $notifiable = $request->recipients()
            ->where(fn ($q) => $q->whereNotNull('notified_at')->orWhere('status', 'signed'))
            ->with('user')->get()->pluck('user')->filter();

        $request = $request->fresh(['recipients.user', 'sender']);
        $this->audit->log('esign', 'cancelled', $request, [], ['reference' => $request->reference]);

        foreach ($notifiable as $person) {
            if ((int) $person->id === (int) $sender->id) {
                continue;
            }
            $this->notify($person, $request, $sender->name.' cancelled "'.$request->title.'"',
                'You no longer need to sign '.$request->reference.'.'.(filled($reason) ? ' Reason: '.$reason : ''));
        }

        return $request;
    }

    public function remind(SignatureRequest $request, User $sender): SignatureRequestRecipient
    {
        abort_unless((int) $request->sender_id === (int) $sender->id, 403);
        $request->loadMissing('recipients.user');
        $current = $request->currentRecipient();

        if (! $current) {
            throw ValidationException::withMessages(['request' => 'Nobody is waiting to sign this request.']);
        }
        if ($request->last_reminded_at && $request->last_reminded_at->gt(now()->subHours(self::REMINDER_GAP_HOURS))) {
            throw ValidationException::withMessages(['request' => 'A reminder was sent less than an hour ago. Please wait before sending another.']);
        }
        if ((int) $current->user_id === (int) $sender->id) {
            throw ValidationException::withMessages(['request' => 'It is your turn to sign this document.']);
        }

        $request->forceFill(['last_reminded_at' => now()])->save();
        $this->event($request, $sender, 'reminded', 'Sent a reminder to '.$current->user->name, $request->current_hash);
        $this->notify($current->user, $request, 'Reminder: please '.$current->verb().' "'.$request->title.'"',
            $sender->name.' is waiting for your '.strtolower($current->roleLabel()).' signature on '.$request->reference.'.'.$this->dueText($request));

        return $current;
    }

    /** Records the first time the person whose turn it is opens the request. */
    public function markViewed(SignatureRequest $request, User $user): void
    {
        $recipient = $request->recipients->first(fn ($r) => (int) $r->user_id === (int) $user->id && $r->status === 'pending');
        if (! $recipient || $recipient->viewed_at) {
            return;
        }

        $recipient->forceFill(['viewed_at' => now()])->save();
        $this->event($request, $user, 'viewed', 'Opened the document', $request->current_hash);
    }

    public function savedSignature(User $user): ?string
    {
        $saved = UserSavedSignature::where('user_id', $user->id)->first();
        if (! $saved || ! Storage::disk(self::DISK)->exists($saved->image_path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode(Storage::disk(self::DISK)->get($saved->image_path));
    }

    /**
     * Save a signature from My Profile (uploaded and cleaned, or drawn, in the
     * browser as a transparent PNG). It is then placed for the person
     * automatically when they sign a document or certificate.
     */
    public function storeSavedSignature(User $user, string $dataUrl): void
    {
        $this->saveSignature($user, $this->decodeSignature($dataUrl));
        $this->audit->log('esign', 'signature_saved', $user, [], ['user_id' => $user->id]);
    }

    /** Checks a PDF signed in the browser and its signature, which is kept on the profile when asked. */
    public function checkSigned(User $user, UploadedFile $pdf, string $signatureDataUrl, bool $remember): void
    {
        $this->assertPdf((string) file_get_contents($pdf->getRealPath()), 'signed_pdf');
        $this->signatureToUse($user, $signatureDataUrl, $remember);
    }

    /** The PNG to sign with: a new signature (kept on the profile when asked), or the saved one. */
    public function signatureToUse(User $user, ?string $dataUrl, bool $remember): string
    {
        if (blank($dataUrl)) {
            return $this->savedSignaturePng($user)
                ?? throw ValidationException::withMessages(['signature' => 'Add your signature: upload a photo of it or draw it.']);
        }

        $png = $this->decodeSignature($dataUrl);
        if ($remember) {
            $this->storeSavedSignature($user, $dataUrl);
        }

        return $png;
    }

    /** The saved signature as raw PNG bytes (for PDFs), or null. */
    public function savedSignaturePng(User|int|null $user): ?string
    {
        $id = $user instanceof User ? $user->id : $user;
        if (! $id) return null;
        $saved = UserSavedSignature::where('user_id', $id)->first();
        if (! $saved || ! Storage::disk(self::DISK)->exists($saved->image_path)) {
            return null;
        }

        return Storage::disk(self::DISK)->get($saved->image_path);
    }

    public function forgetSignature(User $user): void
    {
        $saved = UserSavedSignature::where('user_id', $user->id)->first();
        if ($saved) {
            Storage::disk(self::DISK)->delete($saved->image_path);
            $saved->delete();
        }
    }

    // -------------------------------------------------------------------------

    /**
     * Who signs, in order: the sender (if they sign too), reviewers, approvers, authorisers.
     *
     * @return list<array{0:int,1:string}>
     */
    private function steps(User $sender, array $data): array
    {
        $reviewers = array_values(array_unique(array_map('intval', array_filter($data['reviewers'] ?? []))));
        $approvers = array_values(array_unique(array_map('intval', array_filter($data['approvers'] ?? []))));
        $authorisers = array_values(array_unique(array_map('intval', array_filter($data['authorisers'] ?? []))));
        $listed = [...$reviewers, ...$approvers, ...$authorisers];
        // Other people who simply sign (used by HR workflows such as exit forms; not offered on the e-sign form).
        $signers = array_values(array_diff(array_unique(array_map('intval', array_filter($data['signers'] ?? []))), [$sender->id], $listed));

        if (in_array($sender->id, $listed, true)) {
            throw ValidationException::withMessages(['reviewers' => 'Add yourself with "I need to sign this too", not as a reviewer, approver or authoriser.']);
        }
        if (array_intersect($reviewers, $approvers)) {
            throw ValidationException::withMessages(['approvers' => 'The same person cannot be both a reviewer and an approver.']);
        }
        if (array_intersect($authorisers, [...$reviewers, ...$approvers])) {
            throw ValidationException::withMessages(['authorisers' => 'An authoriser cannot also be a reviewer or an approver.']);
        }
        if (! $listed && ! $signers) {
            throw ValidationException::withMessages(['approvers' => 'Add at least one reviewer, approver or authoriser.']);
        }

        $eligible = User::query()->whereIn('id', [...$signers, ...$listed])
            ->where('user_type', 'staff')->where('status', 'active')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($eligible) !== count($signers) + count($listed)) {
            throw ValidationException::withMessages(['approvers' => 'Reviewers, approvers and authorisers must be active staff members.']);
        }

        $steps = [];
        if (! empty($data['sign_myself'])) {
            $steps[] = [$sender->id, 'signer'];
        }
        foreach ($signers as $id) {
            $steps[] = [$id, 'signer'];
        }
        foreach ($reviewers as $id) {
            $steps[] = [$id, 'reviewer'];
        }
        foreach ($approvers as $id) {
            $steps[] = [$id, 'approver'];
        }
        foreach ($authorisers as $id) {
            $steps[] = [$id, 'authoriser'];
        }

        return $steps;
    }

    /**
     * The boxes the sender marked, grouped by the person who signs in them,
     * kept inside the page.
     *
     * @return array<int, list<array{page:int,x:float,y:float,w:float,h:float}>>
     */
    private function signatureFields(array $placements): array
    {
        $fields = [];
        foreach ($placements as $box) {
            $w = min(1.0, (float) $box['w']);
            $h = min(1.0, (float) $box['h']);
            $fields[(int) $box['user_id']][] = [
                'page' => (int) $box['page'],
                'x' => round(min((float) $box['x'], 1 - $w), 5),
                'y' => round(min((float) $box['y'], 1 - $h), 5),
                'w' => round($w, 5),
                'h' => round($h, 5),
            ];
        }

        return $fields;
    }

    /** Passes the request to the next person, or completes it. */
    private function activateNext(SignatureRequest $request, User $actor): void
    {
        $next = $request->recipients->firstWhere('status', 'waiting');

        if (! $next) {
            $this->complete($request, $actor);

            return;
        }

        $next->forceFill(['status' => 'pending', 'notified_at' => now()])->save();
        $this->event($request, $actor, 'sent', 'Sent to '.$next->user->name.' to '.$next->verb(), $request->current_hash);

        if ((int) $next->user_id === (int) $actor->id) {
            return; // The sender signs first; they are already on the page.
        }

        $sender = $request->sender ?? $actor;
        $this->notify(
            $next->user,
            $request,
            $sender->name.' needs you to '.$next->verb().' "'.$request->title.'"',
            'Please '.$next->verb().' and sign '.$request->reference.' as '.strtolower($next->roleLabel()).'.'
                .(filled($request->message) ? ' Message: '.$request->message : '')
                .$this->dueText($request),
        );
    }

    private function complete(SignatureRequest $request, User $actor): void
    {
        $request->forceFill(['status' => 'completed', 'completed_at' => now(), 'closed_at' => now()])->save();
        $this->event($request, $actor, 'completed', 'Everyone has signed. The document is complete.', $request->current_hash);
        $this->audit->log('esign', 'completed', $request, [], ['reference' => $request->reference]);

        $people = collect([$request->sender])
            ->merge($request->recipients->pluck('user'))
            ->filter()
            ->unique('id');

        foreach ($people as $person) {
            $this->notify($person, $request, '"'.$request->title.'" is fully signed',
                'Everyone has signed '.$request->reference.'. Open it to download the signed PDF and its signature certificate.');
        }
    }

    private function currentRecipientFor(SignatureRequest $locked, User $user): SignatureRequestRecipient
    {
        if (! $locked->isOpen()) {
            throw ValidationException::withMessages(['request' => 'This request is no longer open for signing.']);
        }

        $current = $locked->recipients()->where('status', 'pending')->orderBy('position')->first();
        if (! $current || (int) $current->user_id !== (int) $user->id) {
            throw ValidationException::withMessages(['request' => 'It is not your turn to sign this document.']);
        }

        return $current;
    }

    /** Sender and everyone who has signed, except the person acting. */
    private function peopleToUpdate(SignatureRequest $request, User $actor): Collection
    {
        return collect([$request->sender])
            ->merge($request->recipients->where('status', 'signed')->pluck('user'))
            ->filter()
            ->unique('id')
            ->reject(fn (User $u) => (int) $u->id === (int) $actor->id);
    }

    private function storeVersion(SignatureRequest $request, int $version, string $bytes, User $by): string
    {
        $path = 'esign/'.$request->id.'/v'.$version.'.pdf';
        Storage::disk(self::DISK)->put($path, $bytes);

        SignatureRequestVersion::create([
            'signature_request_id' => $request->id,
            'version' => $version,
            'path' => $path,
            'hash' => hash('sha256', $bytes),
            'size' => strlen($bytes),
            'created_by' => $by->id,
        ]);

        return $path;
    }

    private function saveSignature(User $user, string $png): void
    {
        $path = 'esign/saved/'.$user->id.'.png';
        Storage::disk(self::DISK)->put($path, $png);
        UserSavedSignature::updateOrCreate(['user_id' => $user->id], ['image_path' => $path]);
    }

    private function assertPdf(string $bytes, string $field): void
    {
        if (! str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-')) {
            throw ValidationException::withMessages([$field => 'The file must be a PDF.']);
        }
        if (strlen($bytes) > self::MAX_PDF_KB * 1024) {
            throw ValidationException::withMessages([$field => 'The PDF must be 20 MB or smaller.']);
        }
    }

    private function decodeSignature(string $dataUrl): string
    {
        $prefix = 'data:image/png;base64,';
        $png = str_starts_with($dataUrl, $prefix) ? base64_decode(substr($dataUrl, strlen($prefix)), true) : false;

        if ($png === false || ! str_starts_with($png, "\x89PNG\r\n\x1a\n") || strlen($png) > 1024 * 1024) {
            throw ValidationException::withMessages(['signature' => 'Draw, type or choose your signature before finishing.']);
        }

        $size = @getimagesizefromstring($png);
        if (! $size || $size[0] < 20 || $size[1] < 10 || $size[0] > 4000 || $size[1] > 4000) {
            throw ValidationException::withMessages(['signature' => 'That signature image could not be used. Please draw it again.']);
        }

        return $png;
    }

    private function event(SignatureRequest $request, ?User $user, string $action, string $description, ?string $hash = null): void
    {
        SignatureRequestEvent::create([
            'signature_request_id' => $request->id,
            'user_id' => $user?->id,
            'action' => $action,
            'description' => mb_substr($description, 0, 255),
            'document_hash' => $hash,
            'ip_address' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 512),
        ]);
    }

    private function notify(?User $user, SignatureRequest $request, string $title, string $message): void
    {
        if (! $user) {
            return;
        }

        $this->notifier->notify(
            $user,
            self::NOTIFICATION_TYPE,
            mb_substr($title, 0, 255),
            $message,
            route('staff.signatures.show', $request, false),
            ['signature_request_id' => $request->id, 'reference' => $request->reference],
        );
    }

    private function dueText(SignatureRequest $request): string
    {
        return $request->due_date ? ' Please complete it by '.$request->due_date->format('j M Y').'.' : '';
    }
}
