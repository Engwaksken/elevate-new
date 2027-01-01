<?php

namespace App\Services;

use App\Models\StaffComplaint;
use App\Models\User;
use App\Support\ComplaintAccess;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Raising staff complaints (website and mobile app share this). */
class StaffComplaintService
{
    public const DISK = 'local';

    public function __construct(private NotificationDispatcher $notifier)
    {
    }

    /** @param array{recipient:string,category:string,subject:string,details:string} $data */
    public function create(User $user, array $data, UploadedFile|array|null $attachment = null): StaffComplaint
    {
        $files = Arr::wrap($attachment);
        $complaint = DB::transaction(function () use ($data, $user, $files) {
            $complaint = StaffComplaint::create([
                'reference' => 'TMP-'.Str::random(12),
                'user_id' => $user->id,
                'recipient' => $data['recipient'],
                'category' => $data['category'],
                'subject' => trim($data['subject']),
                'details' => trim($data['details']),
                'attachment_path' => ($files[0] ?? null)?->store('staff-complaints', self::DISK),
                'status' => 'submitted',
            ]);
            $complaint->forceFill(['reference' => sprintf('CMP-%s-%05d', now()->format('Y'), $complaint->id)])->save();
            $complaint->keepMoreFiles(array_slice($files, 1), 'staff-complaints');

            return $complaint;
        });

        $this->notifier->notifyMany(
            ComplaintAccess::handlers($complaint->recipient)->reject(fn ($u) => $u->id === $user->id),
            'staff_complaint',
            'New staff complaint: '.Str::limit($complaint->subject, 120),
            "{$user->name} raised a complaint ({$complaint->category}) addressed to the {$complaint->recipientLabel()}. Reference {$complaint->reference}. Please treat it in confidence.",
            route('staff.complaints.inbox'),
            ['staff_complaint_id' => $complaint->id],
        );

        return $complaint;
    }

    public static function rules(): array
    {
        return [
            'recipient' => ['required', \Illuminate\Validation\Rule::in(array_keys(StaffComplaint::RECIPIENTS))],
            'category' => ['required', \Illuminate\Validation\Rule::in(StaffComplaint::CATEGORIES)],
            'subject' => ['required', 'string', 'max:190'],
            'details' => ['required', 'string', 'max:10000'],
            'attachment' => ['nullable', \App\Support\ManyFiles::rule(['mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'])],
        ];
    }
}
