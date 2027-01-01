<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\StaffComplaint;
use App\Services\NotificationDispatcher;
use App\Support\ComplaintAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Staff raise complaints with HR or the Executive Director and follow them;
 * the people who receive them respond from the Complaints inbox.
 */
class StaffComplaintController extends Controller
{
    private const DISK = 'local';

    public function __construct(private NotificationDispatcher $notifier)
    {
    }

    public function index(Request $request)
    {
        return view('staff.complaints.index', [
            'complaints' => StaffComplaint::with('responder:id,name')->where('user_id', $request->user()->id)->latest()->get(),
            'canHandle' => ComplaintAccess::recipientsFor($request->user()) !== [],
        ]);
    }

    public function store(Request $request, \App\Services\StaffComplaintService $complaints)
    {
        $data = $request->validate(\App\Services\StaffComplaintService::rules(), [], ['recipient' => 'who it is for', 'attachment' => 'supporting document']);
        $complaint = $complaints->create($request->user(), $data, $request->file('attachment'));

        return redirect()->route('staff.complaints.index')->with('success', "Complaint sent to the {$complaint->recipientLabel()} (reference {$complaint->reference}). You'll be notified when they respond.");
    }

    public function inbox(Request $request)
    {
        $recipients = ComplaintAccess::recipientsFor($request->user());
        abort_unless($recipients, 403, 'Only HR and the Executive Director receive staff complaints.');

        $status = $request->get('status', 'open');
        $complaints = StaffComplaint::with(['user:id,name,email', 'responder:id,name'])
            ->whereIn('recipient', $recipients)
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['submitted', 'in_review']))
            ->when(array_key_exists($status, StaffComplaint::STATUSES), fn ($q) => $q->where('status', $status))
            ->latest()->get();

        return view('staff.complaints.inbox', [
            'complaints' => $complaints,
            'status' => $status,
            'recipients' => $recipients,
            'openCount' => StaffComplaint::whereIn('recipient', $recipients)->whereIn('status', ['submitted', 'in_review'])->count(),
        ]);
    }

    public function respond(Request $request, StaffComplaint $complaint)
    {
        abort_unless(ComplaintAccess::canHandle($request->user(), $complaint), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(StaffComplaint::STATUSES))],
            'response' => [Rule::requiredIf(in_array($request->input('status'), ['resolved', 'closed'], true)), 'nullable', 'string', 'max:10000'],
        ], ['response.required' => 'Add a response for the staff member before resolving or closing the complaint.']);

        $complaint->update([
            'status' => $data['status'],
            'response' => filled($data['response'] ?? null) ? trim($data['response']) : $complaint->response,
            'responded_by' => $request->user()->id,
            'responded_at' => now(),
        ]);

        if ($complaint->user) {
            $this->notifier->notify(
                $complaint->user,
                'staff_complaint',
                "Update on your complaint {$complaint->reference}",
                "The {$complaint->recipientLabel()} updated your complaint \"".Str::limit($complaint->subject, 100)."\": {$complaint->statusLabel()}."
                    .(filled($data['response'] ?? null) ? ' Response: '.Str::limit(trim($data['response']), 500) : ''),
                route('staff.complaints.index'),
                ['staff_complaint_id' => $complaint->id],
            );
        }

        return back()->with('success', "Complaint {$complaint->reference} updated and the staff member notified.");
    }

    public function attachment(Request $request, StaffComplaint $complaint)
    {
        abort_unless(ComplaintAccess::canView($request->user(), $complaint), 403);
        if ($more = $complaint->furtherFile($request->query('more'))) {
            return $more->send();
        }
        abort_unless($complaint->attachment_path && Storage::disk(self::DISK)->exists($complaint->attachment_path), 404);

        $extension = pathinfo($complaint->attachment_path, PATHINFO_EXTENSION);

        return Storage::disk(self::DISK)->response($complaint->attachment_path, $complaint->reference.'.'.$extension, [
            'X-Content-Type-Options' => 'nosniff',
        ], in_array(strtolower($extension), ['pdf', 'jpg', 'jpeg', 'png'], true) ? 'inline' : 'attachment');
    }
}
