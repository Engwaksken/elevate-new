<?php

namespace App\Services\Finance;

use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\ConceptNote;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\FinanceRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConceptNoteService
{
    public function __construct(private FinanceNumbers $numbers, private NotificationDispatcher $notifications) {}

    public static function rules(): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:190'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'activity_id' => ['nullable', 'exists:activities,id'],
            'currency' => ['required', 'string', 'size:3'],
            'sections' => ['nullable', 'array'],
            'schedule' => ['nullable', 'array', 'max:60'],
            'schedule.*.date' => ['nullable', 'date'],
            'schedule.*.activity' => ['nullable', 'string', 'max:255'],
            'schedule.*.location' => ['nullable', 'string', 'max:190'],
            'schedule.*.focus' => ['nullable', 'string', 'max:2000'],
            'budget' => ['nullable', 'array', 'max:80'],
            'budget.*.item' => ['nullable', 'string', 'max:255'],
            'budget.*.days' => ['nullable', 'numeric', 'min:0'],
            'budget.*.rate' => ['nullable', 'numeric', 'min:0'],
            'budget.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'budget.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
        foreach (array_keys(ConceptNote::SECTIONS) as $key) {
            $rules['sections.'.$key] = ['nullable', 'string', 'max:20000'];
        }

        return $rules;
    }

    /** Words for error messages, so they name the field the person sees. */
    public static function attributes(): array
    {
        $names = [
            'activity_id' => 'workplan activity',
            'schedule.*.date' => 'schedule date', 'schedule.*.activity' => 'schedule activity', 'schedule.*.location' => 'schedule location', 'schedule.*.focus' => 'schedule focus',
            'budget.*.item' => 'budget item', 'budget.*.days' => 'budget days', 'budget.*.rate' => 'budget rate', 'budget.*.quantity' => 'budget quantity', 'budget.*.remarks' => 'budget remarks',
        ];
        foreach (ConceptNote::SECTIONS as $key => [$heading]) {
            $names['sections.'.$key] = $heading;
        }

        return $names;
    }

    public function save(array $data, User $author, ?ConceptNote $note = null): ConceptNote
    {
        if ($note && ! $note->isEditable()) {
            throw ValidationException::withMessages(['concept_note' => 'Only draft or returned concept notes can be edited.']);
        }

        return DB::transaction(function () use ($data, $author, $note) {
            $sections = array_intersect_key($data['sections'] ?? [], ConceptNote::SECTIONS);
            $attributes = [
                'title' => $data['title'], 'location' => $data['location'] ?? null,
                'start_date' => $data['start_date'] ?? null, 'end_date' => $data['end_date'] ?? null,
                'activity_id' => $data['activity_id'] ?? null, 'currency' => strtoupper($data['currency']),
                'sections' => array_map(fn ($v) => trim((string) $v), $sections),
            ];
            $note = $note
                ? tap($note)->update($attributes)
                : ConceptNote::create($attributes + ['reference_number' => $this->numbers->conceptNote(), 'author_user_id' => $author->id]);

            $note->scheduleItems()->delete();
            foreach (array_values(array_filter($data['schedule'] ?? [], fn ($r) => filled($r['activity'] ?? null))) as $i => $row) {
                $note->scheduleItems()->create(['date' => $row['date'] ?? null, 'activity' => $row['activity'], 'location' => $row['location'] ?? null, 'focus' => $row['focus'] ?? null, 'position' => $i]);
            }
            $note->budgetItems()->delete();
            foreach (array_values(array_filter($data['budget'] ?? [], fn ($r) => filled($r['item'] ?? null))) as $i => $row) {
                $note->budgetItems()->create(['item' => $row['item'], 'days' => $row['days'] ?? 1, 'rate' => $row['rate'] ?? 0, 'quantity' => $row['quantity'] ?? 1, 'remarks' => $row['remarks'] ?? null, 'position' => $i]);
            }
            $note->update(['total_amount' => $note->budgetItems()->sum('amount')]);

            return $note->fresh(['scheduleItems', 'budgetItems']);
        });
    }

    public function submit(ConceptNote $note): void
    {
        if (! $note->isEditable()) {
            throw ValidationException::withMessages(['concept_note' => 'This concept note has already been submitted.']);
        }
        $missing = collect(['background', 'purpose'])->filter(fn ($k) => $note->section($k) === '')->map(fn ($k) => ConceptNote::SECTIONS[$k][0]);
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['sections' => 'Fill in '.$missing->join(' and ').' before submitting.']);
        }
        $from = $note->status;
        $authorization = app(AuthorizationService::class);
        $note->forceFill($authorization->restarted($note) + ['status' => 'submitted', 'submitted_at' => now()])->save();
        if ($note->usesAuthorization() && $note->author) {
            $authorization->submitted($note, $note->author, $from);
        }

        $approvers = User::where('user_type', 'staff')->where('status', 'active')->whereKeyNot($note->author_user_id)
            ->get()->filter(fn (User $u) => $u->hasPermission('concept_notes.approve') && ! ($note->usesAuthorization() && FinanceRoles::isExecutive($u)));
        $this->notifications->notifyMany($approvers, 'concept_note', 'Concept note awaiting approval', "{$note->reference_number}: {$note->title}",
            route('admin.finance.concept-notes.show', $note), ['concept_note_id' => $note->id, 'for_role' => 'Concept note approver']);
    }

    public function decide(ConceptNote $note, User $reviewer, string $decision, ?string $notes): void
    {
        if ($note->status !== 'submitted') {
            throw ValidationException::withMessages(['decision' => 'Only submitted concept notes can be approved or returned.']);
        }
        if (! \App\Support\FinanceAccess::isIndependent($reviewer, $note->author_user_id)) {
            throw ValidationException::withMessages(['decision' => 'You cannot approve your own concept note.']);
        }
        if ($decision === 'returned' && blank($notes)) {
            throw ValidationException::withMessages(['review_notes' => 'Say what needs to change.']);
        }
        if ($note->usesAuthorization()) {
            $this->departmentReview($note, $reviewer, $decision, $notes);

            return;
        }
        $note->update(['status' => $decision, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_notes' => $notes]);

        if ($note->author) {
            $this->notifications->notify($note->author, 'concept_note',
                "Concept note {$note->reference_number} ".($decision === 'approved' ? 'approved' : 'returned for changes'), $notes,
                route('staff.concept-notes.index'), ['concept_note_id' => $note->id]);
        }
    }

    /** The programme or operations lead's review, before Finance and the Executive Director. It approves nothing by itself. */
    private function departmentReview(ConceptNote $note, User $reviewer, string $decision, ?string $notes): void
    {
        if (FinanceRoles::isExecutive($reviewer)) {
            throw ValidationException::withMessages(['decision' => 'The department reviews this first. It comes to the Executive Director after Finance.']);
        }
        if ((int) $reviewer->id === (int) $note->author_user_id) {
            throw ValidationException::withMessages(['decision' => 'You cannot review your own concept note.']);
        }
        $returned = $decision === 'returned';
        $note->update(['status' => $returned ? 'returned' : 'reviewed', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_notes' => $notes]);
        app(AuthorizationService::class)->departmentReviewed($note, $reviewer, $decision, $notes);
    }

    /** Requisition lines from the budget table: quantity = days x quantity, unit cost = rate. */
    public function requisitionItems(ConceptNote $note): array
    {
        return $note->budgetItems->map(fn ($row) => [
            'description' => trim($row->item.($row->remarks ? ' ('.$row->remarks.')' : '')),
            'quantity' => round((float) $row->days * (float) $row->quantity, 2) ?: 1,
            'unit_cost' => (float) $row->rate,
        ])->all();
    }

    /** Copy the budget table onto the activity as budget lines (once). */
    public function addToActivityBudget(ConceptNote $note, User $user): int
    {
        if ($note->status !== 'approved' || ! $note->activity_id) {
            throw ValidationException::withMessages(['concept_note' => 'Only an approved concept note linked to an activity can be added to the budget.']);
        }
        $marker = 'From concept note '.$note->reference_number;
        if (BudgetLine::where('activity_id', $note->activity_id)->where('notes', 'like', $marker.'%')->exists()) {
            throw ValidationException::withMessages(['concept_note' => 'This concept note is already in the activity budget.']);
        }

        DB::transaction(function () use ($note, $user, $marker) {
            foreach ($note->budgetItems as $i => $row) {
                BudgetLine::create([
                    'activity_id' => $note->activity_id, 'code' => $note->reference_number.'.'.($i + 1), 'description' => $row->item,
                    'category' => 'Other', 'quantity' => $row->quantity, 'unit_cost' => $row->rate, 'frequency' => $row->days, 'unit' => 'days',
                    'currency' => $note->currency, 'notes' => trim($marker.'. '.($row->remarks ?? '')), 'created_by' => $user->id,
                ]);
            }
            Activity::whereKey($note->activity_id)->update(['budget' => BudgetLine::where('activity_id', $note->activity_id)->sum('amount')]);
        });

        return $note->budgetItems->count();
    }
}
