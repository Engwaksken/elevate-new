<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class UserNotification extends Model
{
    /** Notification types intended for staff workflows, not the participant inbox. */
    private const PARTICIPANT_HIDDEN_TYPES = [
        'assignment_submitted',
        'assignment_extension_requested',
        'leave',
        'appraisal',
        'task',
        'deliverable',
        'milestone',
        'activity',
        'procurement',
        'workplan',
        'performance',
        'esign',
    ];

    protected $fillable=[
        'user_id',
        'type',
        'title',
        'message',
        'action_url',
        'tracking_token',
        'data',
        'read_at',
        'opened_at',
    ];

    protected $casts=[
        'data'=>'array',
        'read_at'=>'datetime',
        'opened_at'=>'datetime',
    ];

    public function scopeVisibleToParticipant(Builder $query): Builder
    {
        return $query->whereNotIn('type', self::PARTICIPANT_HIDDEN_TYPES);
    }

    /** One person's own notifications. Participants do not see staff workflow types. */
    public function scopeInboxOf(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id)
            ->when($user->user_type === 'participant', fn ($q) => $q->visibleToParticipant());
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'account_admin_notice' => 'Announcement',
            'esign' => 'E-signature',
            'greeting_birthday' => 'Birthday',
            'greeting_holiday' => 'Public holiday',
            'greeting_special' => 'Special day',
            'hr_policy_shared' => 'HR policy',
            'hr_policy_signed' => 'HR policy',
            'hr_policy_reviewed' => 'HR policy',
            'it_support_ticket' => 'IT support ticket',
            'procurement_evaluation', 'procurement_evaluation_report' => 'Quotation evaluation',
            'payment_proof' => 'Supplier payment',
            'payment_receipt' => 'Supplier receipt',
            null, '', 'general' => 'Notification',
            default => ucfirst(str_replace('_', ' ', $this->type)),
        };
    }

    public function icon(): string
    {
        foreach ([
            'greeting_birthday' => 'fa-cake-candles', 'greeting' => 'fa-star', 'account_admin_notice' => 'fa-bullhorn', 'task' => 'fa-list-check', 'leave' => 'fa-umbrella-beach', 'appraisal' => 'fa-chart-line',
            'performance' => 'fa-chart-line', 'procurement' => 'fa-cart-shopping', 'finance' => 'fa-coins', 'payment' => 'fa-coins', 'payroll' => 'fa-coins',
            'concept' => 'fa-file-lines', 'esign' => 'fa-file-signature', 'document' => 'fa-folder-open', 'hr_' => 'fa-id-card', 'contract' => 'fa-file-contract',
            'it_support' => 'fa-life-ring', 'chat' => 'fa-comments', 'certificate' => 'fa-award', 'event' => 'fa-calendar-day', 'appointment' => 'fa-calendar-check',
            'mentor' => 'fa-handshake', 'job' => 'fa-briefcase', 'recruitment' => 'fa-briefcase', 'assignment' => 'fa-book-open', 'lesson' => 'fa-book-open',
            'course' => 'fa-book-open', 'assessment' => 'fa-book-open', 'account' => 'fa-user', 'registration' => 'fa-user-plus', 'role' => 'fa-user-shield',
            'activity' => 'fa-diagram-project', 'workplan' => 'fa-diagram-project', 'milestone' => 'fa-flag', 'deliverable' => 'fa-box',
        ] as $prefix => $icon) {
            if (str_starts_with((string) $this->type, $prefix)) {
                return $icon;
            }
        }

        return 'fa-bell';
    }

    public static function participantHiddenTypes(): array
    {
        return self::PARTICIPANT_HIDDEN_TYPES;
    }

    protected static function booted(): void
    {
        static::creating(function (UserNotification $notification) {
            $notification->tracking_token ??= bin2hex(random_bytes(24));
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function markAsRead(): void
    {
        if ($this->read_at === null) {
            $this->forceFill(['read_at'=>now()])->save();
        }
    }

    public function markOpened(): void
    {
        if ($this->opened_at === null) {
            $this->forceFill(['opened_at'=>now()])->save();
        }
    }
}
