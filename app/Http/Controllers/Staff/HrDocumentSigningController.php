<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Admin\HR\HrComplianceController;
use App\Http\Controllers\Controller;
use App\Models\HrDocumentRequirement;
use App\Models\StaffDocument;
use App\Services\SignatureRequestService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Staff sign HR documents on screen, dragging their signature, name and date
 * onto the PDF: a form HR attached to a required document, or a PDF of their
 * own that HR has not approved yet. The signed PDF goes to HR to review.
 */
class HrDocumentSigningController extends Controller
{
    public function __construct(private readonly SignatureRequestService $signatures)
    {
    }

    public function form(Request $request, HrDocumentRequirement $requirement)
    {
        $this->authoriseForm($request, $requirement);

        return $this->page($request, $requirement->name, $requirement->description, $requirement->form_name, $requirement->form_path,
            route('staff.hr.requirements.document', $requirement), route('staff.hr.requirements.sign.store', $requirement));
    }

    public function formDocument(Request $request, HrDocumentRequirement $requirement)
    {
        $this->authoriseForm($request, $requirement);

        return self::pdfAsText(Storage::disk(StaffDocument::DISK)->get($requirement->form_path));
    }

    public function signForm(Request $request, HrDocumentRequirement $requirement)
    {
        $this->authoriseForm($request, $requirement);
        $file = $this->signedPdf($request, $requirement->form_path);

        MyHrController::replaceUnapproved($request->user(), $requirement->id);
        HrComplianceController::storeDocument($request->user(), $file, ['requirement_id' => $requirement->id])
            ->update(['original_name' => Str::limit(Str::slug($requirement->name), 80, '').'-signed.pdf']);

        return $this->done($requirement->name);
    }

    public function own(Request $request, StaffDocument $document)
    {
        $this->authoriseOwn($request, $document);

        return $this->page($request, $document->title, null, $document->original_name, $document->path,
            route('staff.hr.documents.document', $document), route('staff.hr.documents.sign.store', $document));
    }

    public function ownDocument(Request $request, StaffDocument $document)
    {
        $this->authoriseOwn($request, $document);

        return self::pdfAsText(Storage::disk(StaffDocument::DISK)->get($document->path));
    }

    public function signOwn(Request $request, StaffDocument $document)
    {
        $this->authoriseOwn($request, $document);
        $old = $document->path;
        $file = $this->signedPdf($request, $old);

        $document->update([
            'path' => $file->storeAs('hr/staff-documents/'.$document->user_id, Str::uuid().'.pdf', StaffDocument::DISK),
            'mime_type' => 'application/pdf', 'size' => $file->getSize() ?: 0,
            'status' => 'submitted', 'review_note' => null, 'reviewed_by' => null, 'reviewed_at' => null,
        ]);
        Storage::disk(StaffDocument::DISK)->delete($old);

        return $this->done($document->title);
    }

    /** The PDF as base64 text: some antivirus programs blank PDF responses fetched by a page. */
    public static function pdfAsText(string $bytes)
    {
        return response(base64_encode($bytes), 200, [
            'Content-Type' => 'text/plain; charset=US-ASCII',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function page(Request $request, string $title, ?string $description, ?string $fileName, string $path, string $documentUrl, string $signUrl)
    {
        return view('staff.hr.sign-document', [
            'title' => $title, 'description' => $description, 'fileName' => $fileName, 'documentUrl' => $documentUrl, 'signUrl' => $signUrl,
            'baseHash' => hash('sha256', $path), 'savedSignature' => $this->signatures->savedSignature($request->user()),
        ]);
    }

    /** Every stored file has its own random name, so the path tells whether the document changed meanwhile. */
    private function signedPdf(Request $request, string $currentPath): UploadedFile
    {
        $data = $request->validate([
            'signed_pdf' => ['required', 'file', 'max:'.SignatureRequestService::MAX_PDF_KB],
            'signature' => ['required', 'string', 'max:1500000'],
            'base_hash' => ['required', 'string'],
        ]);
        if (! hash_equals(hash('sha256', $currentPath), $data['base_hash'])) {
            throw ValidationException::withMessages(['signed_pdf' => 'This document changed while you had it open. Reload the page and sign the latest version.']);
        }
        $this->signatures->checkSigned($request->user(), $request->file('signed_pdf'), $data['signature'], $request->boolean('remember'));

        return $request->file('signed_pdf');
    }

    private function done(string $title)
    {
        session()->flash('success', '"'.$title.'" is signed and has been sent to HR to review.');

        return response()->json(['redirect' => route('staff.hr.index', ['tab' => 'documents'])]);
    }

    private function authoriseForm(Request $request, HrDocumentRequirement $requirement): void
    {
        abort_unless($requirement->is_active && $requirement->form_path && Storage::disk(StaffDocument::DISK)->exists($requirement->form_path), 404);
        abort_if(StaffDocument::where('user_id', $request->user()->id)->where('requirement_id', $requirement->id)->where('status', 'approved')->exists(),
            422, 'HR has already approved this document.');
    }

    private function authoriseOwn(Request $request, StaffDocument $document): void
    {
        abort_unless((int) $document->user_id === (int) $request->user()->id, 403);
        abort_if($document->status === 'approved', 422, 'HR has already approved this document.');
        abort_unless($document->isPdf() && Storage::disk(StaffDocument::DISK)->exists($document->path), 404);
    }
}
