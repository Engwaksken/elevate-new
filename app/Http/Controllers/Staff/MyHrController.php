<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Admin\HR\HrComplianceController;
use App\Http\Controllers\Admin\HR\HrPolicyController;
use App\Http\Controllers\Controller;
use App\Models\StaffDocument;
use App\Models\HrDocumentRequirement;
use App\Models\HrPolicy;
use App\Models\HrPolicyAssignment;
use App\Models\User;
use App\Services\HR\HrComplianceService;
use App\Services\HR\PolicySigningService;
use App\Services\SignatureRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Staff self-service: read policies, sign them and send them to HR, upload required HR documents. */
class MyHrController extends Controller
{
    public function __construct(private readonly HrComplianceService $compliance)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $this->compliance->onboard($user, notify: false);

        return view('staff.hr.index', [
            'assignments' => HrPolicyAssignment::with('policy')->where('user_id', $user->id)
                ->whereHas('policy', fn ($q) => $q->where('is_active', true))
                ->get()->sortBy(fn ($a) => [$a->acknowledged_at ? 1 : 0, $a->due_date?->timestamp ?? PHP_INT_MAX])->values(),
            'requirements' => HrDocumentRequirement::where('is_active', true)->orderBy('position')->orderBy('name')->get(),
            'documents' => StaffDocument::where('user_id', $user->id)->latest()->get(),
            // An exit in progress: last day, handover and clearance progress.
            'staffExit' => \App\Models\StaffExit::with(['clearances', 'exitForm.recipients'])
                ->whereHas('employee', fn ($q) => $q->where('user_id', $user->id))
                ->where('status', '!=', 'completed')->latest()->first(),
        ]);
    }

    public function policy(Request $request, HrPolicy $policy, SignatureRequestService $signatures, PolicySigningService $signing)
    {
        $assignment = $this->assignment($request, $policy);
        if ($assignment && ! $assignment->viewed_at) {
            $assignment->update(['viewed_at' => now()]);
        }

        return view('staff.hr.policy', [
            'policy' => $policy, 'assignment' => $assignment, 'savedSignature' => $signatures->savedSignature($request->user()),
            'onScreen' => $signing->isPdf($policy), 'baseHash' => $signing->contentHash($policy),
        ]);
    }

    /** The PDF shown on the page, as text (see HrDocumentSigningController::pdfAsText). */
    public function policyDocument(Request $request, HrPolicy $policy, PolicySigningService $signing)
    {
        $this->assignment($request, $policy);
        abort_unless($signing->isPdf($policy), 404);

        return HrDocumentSigningController::pdfAsText($signing->pdf($policy));
    }

    public function file(Request $request, HrPolicy $policy, PolicySigningService $signing)
    {
        $this->assignment($request, $policy);
        if (! $policy->file_path && $signing->isPdf($policy)) {
            return response()->streamDownload(fn () => print($signing->pdf($policy)), Str::slug($policy->title).'.pdf', ['Content-Type' => 'application/pdf']);
        }
        abort_unless($policy->file_path && Storage::disk(HrPolicy::DISK)->exists($policy->file_path), 404);

        $name = $policy->file_name ?: Str::slug($policy->title).'.pdf';

        return $request->boolean('download')
            ? Storage::disk(HrPolicy::DISK)->download($policy->file_path, $name)
            : Storage::disk(HrPolicy::DISK)->response($policy->file_path, $name);
    }

    /**
     * Sign on the policy itself (pdf), upload a copy signed on paper (upload), or sign a
     * declaration (screen) when the policy is a Word file. Each goes to HR to approve.
     */
    public function sign(Request $request, HrPolicy $policy, PolicySigningService $signing, SignatureRequestService $signatures)
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['pdf', 'screen', 'upload'])],
            'confirm' => ['accepted'],
            'signed_file' => ['required_if:method,upload', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:20480'],
            'signed_pdf' => ['required_if:method,pdf', 'file', 'max:'.SignatureRequestService::MAX_PDF_KB],
            'base_hash' => ['required_if:method,pdf', 'string'],
            'signature' => ['required_if:method,pdf', 'nullable', 'string', 'max:1500000'],
            'signature_source' => ['nullable', Rule::in(['saved', 'new'])],
        ], [
            'confirm.accepted' => 'Tick the box to confirm you have read and understood the policy.',
            'signed_file.required_if' => 'Choose the signed copy to upload.',
        ]);
        $assignment = $this->assignment($request, $policy);
        abort_unless($assignment, 403);
        $assignment->setRelation('policy', $policy)->setRelation('user', $request->user());

        if ($data['method'] === 'pdf') {
            $signatures->checkSigned($request->user(), $request->file('signed_pdf'), $data['signature'], $request->boolean('remember'));
            $signing->signOnDocument($assignment, $request->file('signed_pdf'), $data['base_hash']);
        } elseif ($data['method'] === 'upload') {
            $signing->signWithUpload($assignment, $request->file('signed_file'));
        } elseif ($signing->isPdf($policy)) {
            throw ValidationException::withMessages(['method' => 'Place your signature, name and the date on the policy itself.']);
        } else {
            $useSaved = ($data['signature_source'] ?? 'new') === 'saved';
            if (! $useSaved && blank($data['signature'] ?? null)) {
                throw ValidationException::withMessages(['signature' => 'Add your signature: upload a photo of it or draw it.']);
            }
            $signing->signOnScreen($assignment, $signatures->signatureToUse($request->user(), $useSaved ? null : $data['signature'], $request->boolean('remember_signature')));
        }

        session()->flash('success', 'Your signed copy of "'.$policy->title.'" has been sent to HR for approval.');
        $next = route('staff.hr.index', ['tab' => 'policies']);

        return $request->expectsJson() ? response()->json(['redirect' => $next]) : redirect($next);
    }

    public function signedCopy(Request $request, HrPolicy $policy)
    {
        return HrPolicyController::signedCopyResponse(
            HrPolicyAssignment::with('user')->where('policy_id', $policy->id)->where('user_id', $request->user()->id)->firstOrFail()
        );
    }

    public function upload(Request $request)
    {
        $data = $request->validate([
            'requirement_id' => ['nullable', Rule::exists('hr_document_requirements', 'id')->where('is_active', true)],
            'title' => ['required_without:requirement_id', 'nullable', 'string', 'max:190'],
            'file' => ['required', \App\Support\ManyFiles::rule(['max:10240', 'mimes:pdf,doc,docx,jpg,jpeg,png'])],
        ], ['title.required_without' => 'Name the document you are uploading.']);

        // A new upload for a requirement replaces earlier copies HR has not approved.
        if (! empty($data['requirement_id'])) {
            self::replaceUnapproved($request->user(), (int) $data['requirement_id']);
        }

        HrComplianceController::storeDocument($request->user(), \App\Support\ManyFiles::from($request, 'file'), $data);

        return redirect()->route('staff.hr.index', ['tab' => 'documents'])->with('success', 'Document uploaded. HR will review it.');
    }

    /** A new copy of a required document takes the place of earlier ones HR has not approved. */
    public static function replaceUnapproved(User $user, int $requirementId): void
    {
        StaffDocument::where('user_id', $user->id)->where('requirement_id', $requirementId)
            ->where('status', '!=', 'approved')->get()
            ->each(function (StaffDocument $old) {
                Storage::disk(StaffDocument::DISK)->delete($old->path);
                $old->delete();
            });
    }

    public function download(Request $request, StaffDocument $document)
    {
        abort_unless($document->user_id === $request->user()->id, 403);
        if ($more = $document->furtherFile(request()->query('more'))) {
            return $more->send();
        }
        abort_unless(Storage::disk(StaffDocument::DISK)->exists($document->path), 404);

        return Storage::disk(StaffDocument::DISK)->download($document->path, $document->original_name);
    }

    public function destroy(Request $request, StaffDocument $document)
    {
        abort_unless($document->user_id === $request->user()->id, 403);
        abort_if($document->status === 'approved', 422, 'Approved documents can only be removed by HR.');
        Storage::disk(StaffDocument::DISK)->delete($document->path);
        $document->delete();

        return redirect()->route('staff.hr.index', ['tab' => 'documents'])->with('success', 'Document removed.');
    }

    /** The viewer's copy. Every staff member has one for each active policy; archived ones stay with HR. */
    private function assignment(Request $request, HrPolicy $policy): ?HrPolicyAssignment
    {
        $user = $request->user();
        if ($policy->is_active && $this->compliance->staffQuery()->whereKey($user->id)->exists()) {
            $this->compliance->assignPolicy($policy, [$user->id], null, false);

            return HrPolicyAssignment::where('policy_id', $policy->id)->where('user_id', $user->id)->first();
        }
        abort_unless($user->hasPermission('hr.view'), 403, 'This policy is no longer in use.');

        return null;
    }
}
