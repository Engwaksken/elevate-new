<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\ConceptNote;
use App\Models\FinanceRequisition;
use App\Services\Finance\ConceptNoteService;
use App\Services\Finance\RequisitionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** "My Concept Notes": staff write concept notes in the WITU format, submit them and raise requisitions from them. */
class StaffConceptNoteController extends Controller
{
    public function index(Request $request)
    {
        return view('staff.concept-notes.index', [
            'notes' => ConceptNote::where('author_user_id', $request->user()->id)->with('activity:id,title,activity_code', 'reviewer:id,name', 'approvalActions', 'requisitions:id,concept_note_id,requisition_number,status')
                ->latest()->paginate(15),
        ]);
    }

    public function create()
    {
        return view('finance.concept-notes.form', $this->formData(new ConceptNote(['currency' => 'UGX'])));
    }

    public function store(Request $request, ConceptNoteService $service)
    {
        $note = $service->save($request->validate(ConceptNoteService::rules()), $request->user());

        return $this->afterSave($request, $note, $service);
    }

    public function edit(Request $request, ConceptNote $conceptNote)
    {
        $this->ensureOwn($request, $conceptNote);
        abort_unless($conceptNote->isEditable(), 403, 'Submitted concept notes cannot be edited.');

        return view('finance.concept-notes.form', $this->formData($conceptNote->load('scheduleItems', 'budgetItems')));
    }

    public function update(Request $request, ConceptNote $conceptNote, ConceptNoteService $service)
    {
        $this->ensureOwn($request, $conceptNote);
        $note = $service->save($request->validate(ConceptNoteService::rules()), $request->user(), $conceptNote);

        return $this->afterSave($request, $note, $service);
    }

    public function destroy(Request $request, ConceptNote $conceptNote)
    {
        $this->ensureOwn($request, $conceptNote);
        abort_unless($conceptNote->status === 'draft', 403, 'Only drafts can be deleted.');
        $conceptNote->delete();

        return redirect()->route('staff.concept-notes.index')->with('success', 'Draft concept note deleted.');
    }

    public function pdf(Request $request, ConceptNote $conceptNote)
    {
        $this->ensureOwn($request, $conceptNote);

        return self::renderPdf($conceptNote);
    }

    /** Raise a requisition whose lines come from the approved concept note's budget. */
    public function requisition(Request $request, ConceptNote $conceptNote, ConceptNoteService $notes, RequisitionService $requisitions)
    {
        $this->ensureOwn($request, $conceptNote);
        abort_unless($conceptNote->status === 'approved', 403, 'Only approved concept notes can be turned into a requisition.');
        \App\Support\FinanceCodes::resolveOther($request);
        $data = $request->validate([
            'budget_line_id' => ['required', 'exists:budget_lines,id'],
            'type' => ['required', Rule::in(array_keys(FinanceRequisition::TYPES))],
            'project_code' => ['nullable', 'string', 'max:50'],
            'donor_code' => ['nullable', 'string', 'max:100'],
            'gl_code' => ['nullable', 'string', 'max:100'],
            'needed_by' => ['nullable', 'date'],
            'submit_now' => ['nullable', 'boolean'],
        ]);
        $items = $notes->requisitionItems($conceptNote->load('budgetItems'));
        if ($items === []) {
            throw ValidationException::withMessages(['budget_line_id' => 'The concept note has no budget lines to request.']);
        }

        $requisition = $requisitions->create($data + [
            'purpose' => $conceptNote->title.($conceptNote->subtitle() ? ' ('.$conceptNote->subtitle().')' : ''),
            'concept_note_id' => $conceptNote->id, 'items' => $items,
        ], $request->user(), false);

        if ($request->boolean('submit_now')) {
            try {
                $requisitions->submit($requisition);
            } catch (ValidationException $e) {
                return redirect()->route('staff.requisitions.index')->with('error', "Saved {$requisition->requisition_number} as a draft: ".collect($e->errors())->flatten()->first());
            }
        }

        return redirect()->route('staff.requisitions.index')->with('success', "Requisition {$requisition->requisition_number} created from {$conceptNote->reference_number}.");
    }

    public static function renderPdf(ConceptNote $note)
    {
        $note->load('scheduleItems', 'budgetItems', 'author:id,name', 'reviewer:id,name', 'activity:id,title,activity_code');

        return Pdf::loadView('finance.documents.concept-note', ['note' => $note])->setPaper('a4')
            ->download($note->reference_number.' '.\Illuminate\Support\Str::slug(\Illuminate\Support\Str::limit($note->title, 60, '')).'.pdf');
    }

    private function afterSave(Request $request, ConceptNote $note, ConceptNoteService $service)
    {
        if ($request->input('action') === 'submit') {
            try {
                $service->submit($note);
            } catch (ValidationException $e) {
                return redirect()->route('staff.concept-notes.edit', $note)->withErrors($e->errors());
            }

            return redirect()->route('staff.concept-notes.index')->with('success', "Concept note {$note->reference_number} submitted for approval.");
        }

        return redirect()->route('staff.concept-notes.edit', $note)->with('success', "Concept note {$note->reference_number} saved.");
    }

    private function formData(ConceptNote $note): array
    {
        return [
            'note' => $note,
            'activities' => Activity::orderBy('activity_code')->orderBy('title')->get(['id', 'title', 'activity_code']),
        ];
    }

    private function ensureOwn(Request $request, ConceptNote $note): void
    {
        abort_unless((int) $note->author_user_id === (int) $request->user()->id, 403);
    }
}
