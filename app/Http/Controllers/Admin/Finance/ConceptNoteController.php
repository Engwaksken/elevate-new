<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Concerns\OpensRecordDialogs;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\StaffConceptNoteController;
use App\Models\ConceptNote;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Finance\ConceptNoteService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Approvers and finance see every concept note; approvers approve or return them. */
class ConceptNoteController extends Controller
{
    use OpensRecordDialogs;

    public function index(Request $request)
    {
        return $this->listing($request);
    }

    /** The list, with one note open over it when $dialog names a view. */
    private function listing(Request $request, ?string $dialog = null, array $data = [])
    {
        $query = ConceptNote::with('author:id,name', 'activity:id,title,activity_code', 'reviewer:id,name')->latest();
        if ($status = $request->get('status')) {
            $query->where('status', $status);
        } else {
            $query->where('status', '!=', 'draft');
        }
        if ($search = trim((string) $request->get('search'))) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('reference_number', 'like', "%{$search}%")
                ->orWhereHas('author', fn ($a) => $a->where('name', 'like', "%{$search}%")));
        }

        return view('admin.finance.concept-notes', [
            'dialog' => $dialog, 'dialogData' => $data,
            'notes' => $query->paginate(20)->withPath(route('admin.finance.concept-notes.index'))->withQueryString(),
            'stats' => collect(ConceptNote::STATUS_LABELS)->map(fn ($label, $status) => ConceptNote::where('status', $status)->count()),
        ]);
    }

    public function show(Request $request, ConceptNote $conceptNote)
    {
        $this->authorizeView($conceptNote);

        $view = 'admin.finance.concept-note-show';
        $data = ['note' => $conceptNote->load('scheduleItems', 'budgetItems', 'author', 'reviewer', 'activity', 'requisitions', 'approvalActions')];

        return match (true) {
            $this->wantsDialogOnly($request) => view($view, $data),
            self::seesAll($request->user()) => $this->listing($request, $view, $data),
            default => view('partials.record-page', ['title' => $conceptNote->reference_number, 'backUrl' => route('admin.procurement.dashboard'), 'backLabel' => 'Procurement dashboard', 'dialog' => $view, 'dialogData' => $data]),
        };
    }

    public function decide(Request $request, ConceptNote $conceptNote, ConceptNoteService $service, AuditService $audit)
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'returned'])], 'review_notes' => ['nullable', 'string', 'max:3000']]);
        $old = $conceptNote->toArray();
        $service->decide($conceptNote, $request->user(), $data['decision'], $data['review_notes'] ?? null);
        $audit->log('concept_notes', $data['decision'], $conceptNote, $old, $conceptNote->fresh()->toArray());

        return redirect()->route('admin.finance.concept-notes.index')->with('success', "Concept note {$conceptNote->reference_number} ".($data['decision'] === 'approved' ? 'approved.' : 'returned for changes.'));
    }

    public function addToBudget(Request $request, ConceptNote $conceptNote, ConceptNoteService $service)
    {
        $count = $service->addToActivityBudget($conceptNote->load('budgetItems'), $request->user());

        return back()->with('success', "{$count} budget line(s) added to {$conceptNote->activity?->title}.");
    }

    public function pdf(ConceptNote $conceptNote)
    {
        $this->authorizeView($conceptNote);

        return StaffConceptNoteController::renderPdf($conceptNote);
    }

    /** Finance and approvers see every submitted note; procurement sees approved ones. */
    private function authorizeView(ConceptNote $conceptNote): void
    {
        abort_if($conceptNote->status === 'draft', 404);
        abort_unless($conceptNote->status === 'approved' || self::seesAll(auth()->user()), 403);
    }

    public static function seesAll(User $user): bool
    {
        return $user->hasAnyPermission(['concept_notes.approve', 'finance.view', 'finance.manage', 'finance.approve']);
    }
}
