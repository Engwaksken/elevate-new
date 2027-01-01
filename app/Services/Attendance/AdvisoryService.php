<?php

namespace App\Services\Attendance;

use App\Mail\SystemMail;
use App\Models\AttendanceAdvisory;
use App\Models\AttendanceReport;
use App\Models\AttendanceReportLine;
use App\Models\User;
use App\Services\AuditService;
use App\Services\UserNotificationService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Supportive messages to people whose verified attendance was below the target. Written from the report only. */
class AdvisoryService
{
    public const MAX_ATTEMPTS = 3;

    public function __construct(private UserNotificationService $inApp, private AuditService $audit) {}

    /** One message per person and report version, linked to the one they had for the earlier version. */
    public function draft(AttendanceReport $report): void
    {
        foreach ($report->lines()->where('outcome', 'below')->with('employee.user')->get() as $line) {
            $previous = AttendanceAdvisory::where('employee_id', $line->employee_id)->whereNotNull('sent_at')->whereHas('report', fn ($q) => $q->where('type', $report->type)->whereDate('period_start', $report->period_start))->latest('id')->first();
            AttendanceAdvisory::firstOrCreate(['attendance_report_id' => $report->id, 'employee_id' => $line->employee_id], ['previous_id' => $previous?->id, 'body' => $this->text($report, $line, $previous !== null)]);
        }
    }

    public function text(AttendanceReport $report, AttendanceReportLine $line, bool $revised = false): string
    {
        $target = rtrim(rtrim($report->target, '0'), '.');
        $facts = array_filter([
            $line->absent_days ? $line->absent_days.' day(s) not attended' : null, $line->late_days ? $line->late_days.' late arrival(s)' : null,
            $line->early_days ? $line->early_days.' early departure(s)' : null,
        ]);

        return implode("\n\n", array_filter([
            "Dear {$line->name},",
            $revised ? 'This replaces the earlier message about the same period, because the records were corrected.' : null,
            "Your verified attendance for {$report->period()} was {$line->percentage()} ({$line->attended_days} of {$line->scheduled_days} scheduled days), below the minimum target of {$target}%.",
            $facts ? 'The records show '.implode(', ', $facts).'.' : null,
            'Please plan your working days, arrive on time, and clock in and out every day.',
            'If a day was approved leave, fieldwork or a problem with the device, ask for a correction under My Attendance or talk to HR.',
            'Thank you for your commitment to improvement.',
        ]));
    }

    public function edit(AttendanceAdvisory $advisory, User $user, string $body): void
    {
        $this->ensureDraft($advisory);
        $advisory->update(['body' => $body, 'edited_by' => $user->id]);
        $this->audit->log('attendance', 'advisory_edited', $advisory, [], ['edited_by' => $user->id]);
    }

    /** HR decides not to send this one. */
    public function cancel(AttendanceAdvisory $advisory, User $user, string $reason): void
    {
        $this->ensureDraft($advisory);
        $advisory->update(['status' => 'cancelled', 'note' => $reason, 'edited_by' => $user->id]);
        $this->audit->log('attendance', 'advisory_cancelled', $advisory, [], ['note' => $reason]);
    }

    /** Take back a message that was sent. The person is told, and can still read both. */
    public function withdraw(AttendanceAdvisory $advisory, string $reason): void
    {
        $sent = $advisory->sent_at !== null;
        if (AttendanceAdvisory::whereKey($advisory->id)->whereNull('withdrawn_at')->update(['status' => 'withdrawn', 'withdrawn_at' => now(), 'note' => $reason]) === 0) {
            return;
        }
        $this->audit->log('attendance', 'advisory_withdrawn', $advisory, [], ['note' => $reason]);
        if ($sent && $user = $advisory->employee?->user) {
            rescue(fn () => $this->inApp->send($user, 'attendance', 'An attendance message was withdrawn', "The message about {$advisory->report->period()} no longer applies.", route('staff.attendance.index')));
        }
    }

    public function release(AttendanceReport $report, array $olderReportIds): void
    {
        $report->advisories()->where('status', 'draft')->update(['status' => 'queued']);
        foreach (AttendanceAdvisory::with('report', 'employee.user')->whereIn('attendance_report_id', $olderReportIds)->whereNotIn('status', ['withdrawn', 'cancelled'])->get() as $old) {
            $this->withdraw($old, 'Replaced by version '.$report->version.' of the report.');
        }
    }

    public function sendWaiting(int $limit, ?int $reportId = null): int
    {
        $sent = 0;
        $waiting = AttendanceAdvisory::whereIn('status', ['queued', 'failed'])->where('attempts', '<', self::MAX_ATTEMPTS)
            ->when($reportId, fn ($q) => $q->where('attendance_report_id', $reportId))
            ->where(fn ($q) => $q->whereNull('claimed_at')->orWhere('claimed_at', '<', now()->subMinutes(10)))->orderBy('id')->limit($limit)->pluck('id');
        foreach ($waiting as $id) {
            $sent += $this->send($id) ? 1 : 0;
        }

        return $sent;
    }

    /** Try again by hand after the automatic attempts are used up. */
    public function retry(AttendanceAdvisory $advisory): bool
    {
        AttendanceAdvisory::whereKey($advisory->id)->where('status', 'failed')->update(['attempts' => 0, 'claimed_at' => null]);

        return $this->send($advisory->id);
    }

    private function send(int $id): bool
    {
        // Whoever changes this row first sends it, so nobody gets the message twice.
        $claimed = AttendanceAdvisory::whereKey($id)->whereIn('status', ['queued', 'failed'])->where('attempts', '<', self::MAX_ATTEMPTS)
            ->where(fn ($q) => $q->whereNull('claimed_at')->orWhere('claimed_at', '<', now()->subMinutes(10)))->increment('attempts', 1, ['claimed_at' => now()]);
        if (! $claimed) {
            return false;
        }
        $advisory = AttendanceAdvisory::with('report', 'employee.user')->findOrFail($id);
        $user = $advisory->employee?->user;
        $title = 'About your attendance, '.$advisory->report->period();
        $url = route('staff.attendance.index').'#messages';
        $problems = [];
        if (! $advisory->sent_in_app) {
            try {
                $user ? $this->inApp->send($user, 'attendance', $title, 'HR sent you a message about your attendance.', $url) : throw new \RuntimeException('no account');
                $advisory->sent_in_app = true;
            } catch (Throwable $e) {
                report($e);
                $problems[] = 'not shown in the system';
            }
        }
        if (! $advisory->sent_email) {
            try {
                filled($user?->email) ? Mail::to($user->email)->send(new SystemMail(subjectLine: $title, heading: $title, lines: explode("\n\n", $advisory->body), actionUrl: $url, actionLabel: 'Open My Attendance')) : throw new \RuntimeException('no email address');
                $advisory->sent_email = true;
            } catch (Throwable $e) {
                report($e);
                $problems[] = blank($user?->email) ? 'no email address' : 'the email was not accepted';
            }
        }
        $done = $advisory->sent_in_app && $advisory->sent_email;
        $advisory->fill(['status' => $done ? 'sent' : 'failed', 'claimed_at' => null, 'note' => $problems ? ucfirst(implode(', ', $problems)).'.' : null]);
        if ($advisory->sent_at === null && ($advisory->sent_in_app || $advisory->sent_email)) {
            $advisory->sent_at = now();
        }
        $advisory->save();
        $this->audit->log('attendance', $done ? 'advisory_sent' : 'advisory_not_delivered', $advisory, [], ['attempt' => $advisory->attempts, 'in_app' => $advisory->sent_in_app, 'email' => $advisory->sent_email]);

        return $done;
    }

    private function ensureDraft(AttendanceAdvisory $advisory): void
    {
        if ($advisory->status !== 'draft') {
            throw ValidationException::withMessages(['body' => 'This message is no longer a draft.']);
        }
    }
}
