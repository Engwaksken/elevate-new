<?php

namespace App\Services\HR;

use App\Models\HrPolicy;
use App\Models\HrPolicyAssignment;
use App\Models\StaffDocument;
use App\Models\User;
use App\Services\AuditService;
use App\Services\NotificationDispatcher;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff sign a policy (dragging their signature, name and date onto it, or
 * uploading a signed copy) and it goes
 * to HR, who approve it or return it with a reason. An approved copy is also
 * filed in the person's HR documents, so it survives a new policy version.
 */
class PolicySigningService
{
    public function __construct(
        private readonly NotificationDispatcher $notifier,
        private readonly AuditService $audit,
    ) {
    }

    /** Whether the policy can be opened and signed on screen: a PDF, or typed text. Word files cannot. */
    public function isPdf(HrPolicy $policy): bool
    {
        return $policy->file_path
            ? strtolower(pathinfo($policy->file_path, PATHINFO_EXTENSION)) === 'pdf' && Storage::disk(HrPolicy::DISK)->exists($policy->file_path)
            : filled($policy->body);
    }

    /** The PDF staff read and sign. Typed policies get one with lines for the signature, name and date. */
    public function pdf(HrPolicy $policy): string
    {
        return $policy->file_path
            ? (string) Storage::disk(HrPolicy::DISK)->get($policy->file_path)
            : Pdf::loadView('staff.hr.policy-text-pdf', ['policy' => $policy])->setPaper('a4')->output();
    }

    /** Changes whenever the policy does, so nobody signs a version HR has since replaced. */
    public function contentHash(HrPolicy $policy): string
    {
        return hash('sha256', implode('|', [$policy->file_path, $policy->title, $policy->version, $policy->file_path ? '' : $policy->body]));
    }

    /** The signature, name and date were placed on the policy itself, in the browser. */
    public function signOnDocument(HrPolicyAssignment $assignment, UploadedFile $pdf, string $baseHash): void
    {
        $this->ensureCanSign($assignment);
        $policy = $assignment->policy;
        if (! hash_equals($this->contentHash($policy), $baseHash)) {
            throw ValidationException::withMessages(['signed_pdf' => 'This policy changed while you had it open. Reload the page and sign the latest version.']);
        }
        $path = $pdf->storeAs($this->folder($assignment), Str::uuid().'.pdf', HrPolicy::DISK);
        $this->submit($assignment, $path, $this->signedName($policy));
    }

    public function signWithUpload(HrPolicyAssignment $assignment, UploadedFile $file): void
    {
        $this->ensureCanSign($assignment);
        $path = $file->storeAs($this->folder($assignment), Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), HrPolicy::DISK);
        $this->submit($assignment, $path, mb_substr($file->getClientOriginalName(), 0, 255));
    }

    /** Word policies cannot be opened on screen: the signature goes on a declaration page naming the policy and version. */
    public function signOnScreen(HrPolicyAssignment $assignment, string $signaturePng): void
    {
        $this->ensureCanSign($assignment);
        $policy = $assignment->policy;
        $disk = Storage::disk(HrPolicy::DISK);

        $pdf = Pdf::loadView('staff.hr.policy-declaration', [
            'policy' => $policy,
            'user' => $assignment->user,
            'signature' => 'data:image/png;base64,'.base64_encode($signaturePng),
            'signedAt' => now(),
            'ip' => request()->ip(),
            'fingerprint' => $policy->file_path && $disk->exists($policy->file_path) ? hash('sha256', $disk->get($policy->file_path)) : null,
        ])->setPaper('a4')->output();

        $path = $this->folder($assignment).'/'.Str::uuid().'.pdf';
        $disk->put($path, $pdf);
        $this->submit($assignment, $path, $this->signedName($policy));
    }

    public function approve(HrPolicyAssignment $assignment, User $by): bool
    {
        $approved = DB::transaction(function () use ($assignment, $by) {
            $locked = $this->lockSubmitted($assignment);
            if (! $locked) {
                return false;
            }
            $locked->update(['status' => 'approved', 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => null]);
            $this->fileSignedCopy($locked, $by);

            return true;
        });

        if ($approved) {
            $this->tellStaff($assignment, 'Signed policy approved: '.$assignment->policy->title,
                'HR has approved your signed copy of the '.$assignment->policy->title.' policy.', false);
            $this->log('approved', $assignment);
        }

        return $approved;
    }

    public function sendBack(HrPolicyAssignment $assignment, User $by, string $reason): bool
    {
        $returned = DB::transaction(function () use ($assignment, $by, $reason) {
            $locked = $this->lockSubmitted($assignment);

            return $locked && $locked->update([
                'status' => 'returned', 'acknowledged_at' => null, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $reason,
            ]);
        });

        if ($returned) {
            $this->tellStaff($assignment, 'Please sign again: '.$assignment->policy->title,
                'HR could not accept your signed copy of the '.$assignment->policy->title.' policy: '.$reason, true);
            $this->log('returned', $assignment);
        }

        return $returned;
    }

    /** A revised policy must be read and signed again by everyone. Approved copies stay on each person's HR file. */
    public function startNewVersion(HrPolicy $policy): void
    {
        $paths = $policy->assignments()->whereNotNull('signed_path')->pluck('signed_path')->all();
        $policy->assignments()->update([
            'status' => 'pending', 'acknowledged_at' => null, 'viewed_at' => null, 'signed_path' => null, 'signed_name' => null,
            'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null,
            'due_date' => $policy->requires_acknowledgement ? now()->addDays(max(1, (int) $policy->due_days))->toDateString() : null,
        ]);
        Storage::disk(HrPolicy::DISK)->delete($paths);

        $this->notifier->notifyMany(User::whereIn('id', $policy->assignments()->pluck('user_id'))->where('status', 'active')->get(),
            'hr_policy_shared', 'Updated policy: '.$policy->title,
            'The '.$policy->title.' policy has been revised. Please read the new version'.($policy->requires_acknowledgement ? ' and sign it again.' : '.'),
            route('staff.hr.policies.show', $policy));
    }

    private function submit(HrPolicyAssignment $assignment, string $path, string $name): void
    {
        $old = $assignment->signed_path;
        $assignment->update([
            'status' => 'submitted', 'acknowledged_at' => now(), 'viewed_at' => $assignment->viewed_at ?? now(),
            'signed_path' => $path, 'signed_name' => $name,
            'reviewed_by' => null, 'reviewed_at' => null, 'review_note' => null,
        ]);
        if ($old) {
            Storage::disk(HrPolicy::DISK)->delete($old);
        }
        $this->log('signed', $assignment);

        // In the app only: an email for every signature would flood HR.
        $hr = User::where('user_type', 'staff')->where('status', 'active')->whereKeyNot($assignment->user_id)->get()
            ->filter(fn (User $user) => $user->hasPermission('hr.manage'));
        $this->notifier->notifyMany($hr, 'hr_policy_signed', $assignment->user->name.' signed '.$assignment->policy->title,
            'Check the signed copy and approve it or send it back.',
            route('admin.hr.policies.show', [$assignment->policy_id, 'status' => 'submitted']), ['for_role' => 'HR'], false);
    }

    private function ensureCanSign(HrPolicyAssignment $assignment): void
    {
        $problem = match (true) {
            ! $assignment->policy->is_active => 'This policy is no longer in use.',
            ! $assignment->policy->requires_acknowledgement => 'This policy is for information and does not need signing.',
            $assignment->status === 'approved' => 'HR has already approved your signed copy.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['policy' => $problem]);
        }
    }

    private function lockSubmitted(HrPolicyAssignment $assignment): ?HrPolicyAssignment
    {
        return HrPolicyAssignment::whereKey($assignment->id)->where('status', 'submitted')->lockForUpdate()->first();
    }

    private function fileSignedCopy(HrPolicyAssignment $assignment, User $by): void
    {
        $disk = Storage::disk(HrPolicy::DISK);
        if (! $assignment->signed_path || ! $disk->exists($assignment->signed_path)) {
            return;
        }
        $path = 'hr/staff-documents/'.$assignment->user_id.'/'.Str::uuid().'.'.pathinfo($assignment->signed_path, PATHINFO_EXTENSION);
        Storage::disk(StaffDocument::DISK)->put($path, $disk->get($assignment->signed_path));
        $policy = $assignment->policy;
        StaffDocument::create([
            'user_id' => $assignment->user_id,
            'title' => mb_substr('Signed policy: '.$policy->title.($policy->version ? ' (version '.$policy->version.')' : ''), 0, 190),
            'path' => $path,
            'original_name' => $assignment->signed_name,
            'mime_type' => $disk->mimeType($assignment->signed_path) ?: null,
            'size' => $disk->size($assignment->signed_path),
            'status' => 'approved',
            'reviewed_by' => $by->id,
            'reviewed_at' => now(),
        ]);
    }

    private function tellStaff(HrPolicyAssignment $assignment, string $title, string $message, bool $email): void
    {
        $this->notifier->notify($assignment->user, 'hr_policy_reviewed', $title, $message,
            route('staff.hr.policies.show', $assignment->policy_id), [], $email);
    }

    private function log(string $action, HrPolicyAssignment $assignment): void
    {
        $this->audit->log('hr_policies', $action, $assignment, [], ['policy' => $assignment->policy->title, 'staff' => $assignment->user->name]);
    }

    private function signedName(HrPolicy $policy): string
    {
        return Str::limit(Str::slug($policy->title), 80, '').'-signed.pdf';
    }

    private function folder(HrPolicyAssignment $assignment): string
    {
        return 'hr/policies/signed/'.$assignment->policy_id;
    }
}
