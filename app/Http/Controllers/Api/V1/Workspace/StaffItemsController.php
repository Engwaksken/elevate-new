<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Models\ExitClearance;
use App\Models\SignatureRequest;
use App\Models\StaffComplaint;
use App\Services\ExitClearanceService;
use App\Services\StaffComplaintService;
use Illuminate\Http\Request;

/** Exit clearances, complaints and documents to sign, for staff in the app. */
class StaffItemsController extends Controller
{
    /* ------------------------------------------------------- exit clearances */

    public function clearances(Request $request)
    {
        $user = $request->user();
        $mine = ExitClearance::with(['staffExit.employee.user', 'staffExit.clearances'])
            ->where('responsible_user_id', $user->id)
            ->whereHas('staffExit', fn ($q) => $q->where('status', '!=', 'completed'))
            ->get();

        $row = fn (ExitClearance $c) => [
            'id' => $c->id,
            'area' => $c->clearance_area,
            'status' => $c->status,
            'remarks' => $c->remarks,
            'staff_member' => $c->staffExit?->employee?->user?->name,
            'exit_type' => $c->staffExit ? ucfirst(str_replace('_', ' ', (string) $c->staffExit->exit_type)) : null,
            'last_working_date' => $c->staffExit?->last_working_date?->toDateString(),
            'now_with' => $c->staffExit?->currentClearance()?->clearance_area,
            'route' => $c->staffExit?->clearances->map(fn ($s) => ['area' => $s->clearance_area, 'status' => $s->status])->values(),
        ];

        return response()->json([
            'to_sign' => $mine->filter(fn ($c) => $c->status !== 'cleared' && $c->staffExit?->currentClearance()?->id === $c->id)->map($row)->values(),
            'upcoming' => $mine->filter(fn ($c) => $c->status !== 'cleared' && $c->staffExit?->currentClearance()?->id !== $c->id)->map($row)->values(),
            'signed_name' => $user->name,
        ]);
    }

    public function signClearance(Request $request, ExitClearance $clearance, ExitClearanceService $service)
    {
        abort_unless($service->canSign($request->user(), $clearance), 403, 'This clearance is not waiting for your signature.');

        $data = $request->validate([
            'signed_name' => ['required', 'string', 'max:190'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Confirm that nothing is outstanding.'], ['signed_name' => 'your full name']);

        $service->sign($clearance, $request->user(), trim($data['signed_name']), $data['remarks'] ?? null);
        $next = $clearance->staffExit()->with('clearances')->first()?->currentClearance();

        return response()->json(['message' => 'Signed. '.($next
            ? "It has gone to {$next->clearance_area} next."
            : 'That was the last signature: HR has been told the clearance is complete.')]);
    }

    public function flagClearance(Request $request, ExitClearance $clearance, ExitClearanceService $service)
    {
        abort_unless($service->canSign($request->user(), $clearance), 403, 'This clearance is not waiting for you.');
        $data = $request->validate(['issue' => ['required', 'string', 'max:2000']], [], ['issue' => 'what is outstanding']);
        $service->flag($clearance, $request->user(), trim($data['issue']));

        return response()->json(['message' => 'Put on hold. HR and the staff member have been told what is outstanding.']);
    }

    /* ------------------------------------------------------------ complaints */

    public function complaints(Request $request)
    {
        return response()->json([
            'recipients' => collect(StaffComplaint::RECIPIENTS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'categories' => StaffComplaint::CATEGORIES,
            'complaints' => StaffComplaint::with('responder:id,name')->where('user_id', $request->user()->id)->latest()->get()
                ->map(fn (StaffComplaint $c) => [
                    'id' => $c->id,
                    'reference' => $c->reference,
                    'recipient' => $c->recipientLabel(),
                    'category' => $c->category,
                    'subject' => $c->subject,
                    'details' => $c->details,
                    'status' => $c->status,
                    'status_label' => $c->statusLabel(),
                    'response' => $c->response,
                    'responder' => $c->responder?->name,
                    'responded_at' => $c->responded_at?->toIso8601String(),
                    'created_at' => $c->created_at?->toIso8601String(),
                ])->values(),
        ]);
    }

    public function storeComplaint(Request $request, StaffComplaintService $service)
    {
        $data = $request->validate(StaffComplaintService::rules(), [], ['recipient' => 'who it is for', 'attachment' => 'supporting document']);
        $complaint = $service->create($request->user(), $data, $request->file('attachment'));

        return response()->json([
            'message' => "Complaint sent to the {$complaint->recipientLabel()} (reference {$complaint->reference}). You'll be notified when they respond.",
            'reference' => $complaint->reference,
        ], 201);
    }

    /* ------------------------------------------------------ documents to sign */

    public function signatures(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'documents' => SignatureRequest::with(['sender:id,name', 'recipients'])->awaiting($user->id)->latest()->limit(50)->get()
                ->filter(fn (SignatureRequest $r) => (int) $r->currentRecipient()?->user_id === (int) $user->id)
                ->map(fn (SignatureRequest $r) => [
                    'id' => $r->id,
                    'reference' => $r->reference,
                    'title' => $r->title,
                    'message' => $r->message,
                    'sender' => $r->sender?->name,
                    'action' => $r->currentRecipient()?->actionLabel(),
                    'due_date' => $r->due_date?->toDateString(),
                    'overdue' => $r->isOverdue(),
                    'path' => HomeController::pathOf(route('staff.signatures.show', $r)),
                ])->values(),
        ]);
    }
}
