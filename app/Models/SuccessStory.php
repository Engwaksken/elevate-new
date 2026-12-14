<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A participant's story of change. Only approved stories with recorded
 * consent appear in reports; anonymised stories never show the name.
 */
class SuccessStory extends Model
{
    use SoftDeletes;

    public const CONSENT_SCOPES = [
        'internal' => 'Internal use only',
        'donors' => 'Donor and partner reports',
        'public' => 'Public (website, social media)',
    ];

    protected $fillable = [
        'user_id', 'participant_name', 'programme_id', 'project_id', 'cohort_id', 'course_id', 'participant_outcome_id',
        'title', 'summary', 'before_situation', 'support_received', 'change_achieved', 'quote', 'story_date', 'location',
        'consent_obtained', 'consent_date', 'consent_scope', 'anonymise', 'status',
        'submitted_by', 'reviewed_by', 'reviewed_at', 'review_note',
    ];

    protected $casts = [
        'story_date' => 'date',
        'consent_date' => 'date',
        'consent_obtained' => 'boolean',
        'anonymise' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function participant() { return $this->belongsTo(User::class, 'user_id'); }
    public function programme() { return $this->belongsTo(Programme::class); }
    public function project() { return $this->belongsTo(Project::class); }
    public function cohort() { return $this->belongsTo(Cohort::class); }
    public function course() { return $this->belongsTo(Course::class); }
    public function submitter() { return $this->belongsTo(User::class, 'submitted_by'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }

    /** Approved, with consent: the only stories reports may use. */
    public function scopeReportable($query)
    {
        return $query->where('status', 'approved')->where('consent_obtained', true);
    }

    /** The name a report may show. */
    public function displayName(): string
    {
        if ($this->anonymise) {
            return 'Participant (name withheld)';
        }

        return $this->participant_name ?: ($this->participant?->name ?? 'Participant');
    }
}
