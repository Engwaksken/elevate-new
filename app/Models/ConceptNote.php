<?php

namespace App\Models;

use App\Models\Concerns\NeedsAuthorization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Concept note in the WITU format: numbered sections, a field-activity schedule and a budget. */
class ConceptNote extends Model
{
    use NeedsAuthorization;

    /**
     * Sections in print order: key => [heading, hint, style].
     * style: text (paragraphs), list (numbered), bullets, schedule (table), budget (table).
     */
    public const SECTIONS = [
        'background' => ['Background', 'Context: the programme, partners and why this work is happening.', 'text'],
        'rationale' => ['Rationale', 'Why this activity is needed now and what it gives the organisation.', 'text'],
        'purpose' => ['Purpose', 'One or two sentences on the overall aim.', 'text'],
        'objectives' => ['Specific Objectives', 'One objective per line.', 'list'],
        'questions' => ['Key Learning Questions', 'One question per line.', 'bullets'],
        'schedule' => ['Scope and Activities', '', 'schedule'],
        'approach' => ['Proposed Approach', 'One point per line. Start with "Heading: detail" to bold the heading.', 'bullets'],
        'outputs' => ['Expected Outputs', 'One output per line.', 'bullets'],
        'contribution' => ['Expected Contribution', 'What WITU staff will bring.', 'text'],
        'duration' => ['Duration and Travel', 'Dates, days and travel involved.', 'text'],
        'budget' => ['Budget', 'Optional note shown above the budget table.', 'budget'],
        'considerations' => ['Key Considerations', 'One point per line.', 'bullets'],
    ];

    public const STATUS_LABELS = ['draft' => 'Draft', 'submitted' => 'Awaiting approval', 'approved' => 'Approved', 'returned' => 'Returned for changes', 'reviewed' => 'Awaiting Accountant review', 'finance_reviewed' => 'Awaiting financial approval', 'finance_approved' => 'Awaiting authorization', 'rejected' => 'Rejected'];

    protected $fillable = ['reference_number', 'title', 'location', 'start_date', 'end_date', 'activity_id', 'author_user_id', 'sections', 'currency', 'total_amount', 'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_notes'];

    protected $attributes = ['status' => 'draft', 'currency' => 'UGX', 'total_amount' => 0];

    protected $casts = ['sections' => 'array', 'start_date' => 'date', 'end_date' => 'date', 'total_amount' => 'decimal:2', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];

    /** Approved before the Executive Director's step existed, or authorized by them: the label says which. */
    public function statusLabel(): string
    {
        return $this->usesAuthorization() && $this->status === 'approved' ? 'Authorized' : (self::STATUS_LABELS[$this->status] ?? $this->status);
    }

    public function authorizationKind(): string { return 'concept_note'; }
    public function requesterId(): ?int { return $this->author_user_id; }
    public function reference(): string { return (string) $this->reference_number; }
    public function headline(): string { return (string) $this->title; }
    public function terms(): array { return [self::decimalText($this->total_amount), (string) $this->currency]; }
    public function reviewStatuses(): array { return ['reviewed']; }
    public function authorizedStatus(): string { return 'approved'; }
    public static function committedStatuses(): array { return ['approved']; }
    public static function returnedStatus(): string { return 'returned'; }
    public function requesterUrl(): string { return route('staff.concept-notes.show', $this); }
    public function financeUrl(): string { return route('admin.finance.concept-notes.show', $this); }

    protected function materialTerms(): array
    {
        $sections = array_filter((array) $this->sections, 'filled');
        ksort($sections);

        return [
            (string) $this->title, (string) $this->location, $this->start_date?->toDateString(), $this->end_date?->toDateString(), $this->activity_id, $sections,
            $this->budgetItems()->get()->map(fn ($b) => [$b->item, self::decimalText($b->days), self::decimalText($b->rate), self::decimalText($b->quantity), (string) $b->remarks])->all(),
            $this->scheduleItems()->get()->map(fn ($s) => [(string) $s->date, $s->activity, (string) $s->location, (string) $s->focus])->all(),
        ];
    }

    public function author(): BelongsTo { return $this->belongsTo(User::class, 'author_user_id'); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function activity(): BelongsTo { return $this->belongsTo(Activity::class); }
    public function scheduleItems(): HasMany { return $this->hasMany(ConceptNoteScheduleItem::class)->orderBy('position'); }
    public function budgetItems(): HasMany { return $this->hasMany(ConceptNoteBudgetItem::class)->orderBy('position'); }
    public function requisitions(): HasMany { return $this->hasMany(FinanceRequisition::class); }

    public function section(string $key): string
    {
        return trim((string) ($this->sections[$key] ?? ''));
    }

    /** Non-empty lines of a list section. */
    public function lines(string $key): array
    {
        return array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', $l)), preg_split('/\R/', $this->section($key)))));
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned'], true);
    }

    /** "Western Uganda | 13–16 October 2026" */
    public function subtitle(): string
    {
        $dates = match (true) {
            ! $this->start_date => null,
            ! $this->end_date || $this->end_date->isSameDay($this->start_date) => $this->start_date->format('j F Y'),
            $this->start_date->isSameMonth($this->end_date) => $this->start_date->format('j').'–'.$this->end_date->format('j F Y'),
            $this->start_date->isSameYear($this->end_date) => $this->start_date->format('j F').' – '.$this->end_date->format('j F Y'),
            default => $this->start_date->format('j F Y').' – '.$this->end_date->format('j F Y'),
        };

        return implode(' | ', array_filter([$this->location, $dates]));
    }
}
