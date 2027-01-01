<?php

namespace App\Services\Attendance;

use App\Models\AttendancePunch;
use App\Models\AttendanceReport;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Prepares, verifies and releases weekly and monthly reports. */
class AttendanceReports
{
    public function __construct(private AttendanceCalculator $calculator, private AttendanceSettings $settings, private AdvisoryService $advisories, private AuditService $audit) {}

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the week or calendar month the date is in */
    public function period(string $type, string $date): array
    {
        $day = CarbonImmutable::parse($date)->startOfDay();
        if ($type === 'monthly') {
            return [$day->startOfMonth()->startOfDay(), $day->endOfMonth()->startOfDay()];
        }
        $start = $day->subDays(($day->isoWeekday() - (int) $this->settings->get('week_starts') + 7) % 7);

        return [$start, $start->addDays(6)];
    }

    /** A new report, a fresh calculation of a draft, or a new version of one that was already verified. */
    public function prepare(string $type, string $date, User $user, ?string $reason = null): AttendanceReport
    {
        [$from, $to] = $this->period($type, $date);
        if ($from->isFuture()) {
            $this->fail('date', 'This period has not started.');
        }

        return DB::transaction(function () use ($type, $from, $to, $user, $reason) {
            $latest = AttendanceReport::where('type', $type)->whereDate('period_start', $from)->orderByDesc('version')->lockForUpdate()->first();
            if ($latest && $latest->status !== 'draft' && blank($reason)) {
                $this->fail('reason', 'This period already has a verified report. Say why it needs a new version.');
            }
            $report = $latest?->status === 'draft' ? $latest : AttendanceReport::create([
                'type' => $type, 'period_start' => $from->toDateString(), 'period_end' => $to->toDateString(), 'version' => ($latest?->version ?? 0) + 1,
                'target' => $this->settings->get('target'), 'revision_reason' => $latest ? $reason : null,
            ]);
            $lines = $this->calculate($from, $to);
            $report->lines()->delete();
            foreach (array_chunk($lines, 100) as $chunk) {
                $report->lines()->insert(array_map(fn ($l) => ['attendance_report_id' => $report->id, 'days' => json_encode($l['days'])] + $l, $chunk));
            }
            $report->update(['generated_by' => $user->id, 'target' => $this->settings->get('target'), 'data_hash' => $this->hash($lines)]);
            $this->audit->log('attendance', 'report_prepared', $report, [], $report->only(['type', 'period_start', 'version']));

            return $report;
        });
    }

    /** Clock times, leave, corrections or rules changed after the report was prepared. */
    public function outOfDate(AttendanceReport $report): bool
    {
        return $report->data_hash !== $this->hash($this->calculate(CarbonImmutable::parse($report->period_start), CarbonImmutable::parse($report->period_end)));
    }

    /** HR confirms the figures. Messages for people below the target are drafted, not sent. */
    public function verify(AttendanceReport $report, User $user): AttendanceReport
    {
        return DB::transaction(function () use ($report, $user) {
            $report = AttendanceReport::lockForUpdate()->findOrFail($report->id);
            if ($report->status !== 'draft') {
                $this->fail('report', 'This report is already verified.');
            }
            if (! $this->settings->confirmed()) {
                $this->fail('report', 'Confirm the attendance rules under Settings first. They are still proposals.');
            }
            if (! $report->period_end->copy()->endOfDay()->isPast()) {
                $this->fail('report', 'The period has not ended.');
            }
            if ($this->outOfDate($report)) {
                $this->fail('report', 'The records changed after this report was prepared. Prepare it again, then check it.');
            }
            $report->update(['status' => 'verified', 'verified_by' => $user->id, 'verified_at' => now()]);
            $this->advisories->draft($report);
            $this->audit->log('attendance', 'report_verified', $report, ['status' => 'draft'], ['status' => 'verified', 'version' => $report->version]);

            return $report;
        });
    }

    /** Show the report to staff and supervisors, replace the earlier version and send the messages. */
    public function release(AttendanceReport $report, User $user): AttendanceReport
    {
        $report = DB::transaction(function () use ($report, $user) {
            $report = AttendanceReport::lockForUpdate()->findOrFail($report->id);
            if ($report->status !== 'verified') {
                $this->fail('report', $report->status === 'draft' ? 'Verify the report first.' : 'This report was already released or replaced.');
            }
            $report->update(['status' => 'released', 'released_by' => $user->id, 'released_at' => now()]);
            $older = AttendanceReport::where('type', $report->type)->whereDate('period_start', $report->period_start)->where('version', '<', $report->version)->get();
            AttendanceReport::whereKey($older->modelKeys())->update(['status' => 'superseded']);
            $this->advisories->release($report, $older->modelKeys());
            $this->audit->log('attendance', 'report_released', $report, ['status' => 'verified'], ['status' => 'released', 'version' => $report->version]);

            return $report;
        });
        // A few now; the scheduler sends the rest, so a slow mail server does not hold up the page.
        $this->advisories->sendWaiting(5, $report->id);

        return $report;
    }

    private function calculate(CarbonImmutable $from, CarbonImmutable $to): array
    {
        // People who left are included only while they still worked in the period.
        $employees = Employee::with('user:id,name', 'department:id,name')->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', $to))
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'exited')->orWhereIn('id', DB::table('staff_exits')->whereDate('last_working_date', '>=', $from)->select('employee_id'))
                ->orWhereIn('id', AttendancePunch::whereNotNull('employee_id')->whereBetween('punched_at', [$from, $to->endOfDay()])->select('employee_id')))
            ->where(fn ($q) => $q->whereNull('attendance_removed_at')->orWhereNull('status')->orWhere('status', '!=', 'exited'))
            ->whereHas('user')->orderBy('id')->get();
        $lines = [];
        foreach ($employees->chunk(100) as $chunk) {
            foreach ($this->calculator->days($chunk->values(), $from, $to) as $id => $days) {
                $employee = $chunk->firstWhere('id', $id);
                $lines[] = ['employee_id' => $id, 'name' => $employee->user->name, 'employee_number' => $employee->employee_number, 'department' => $employee->department?->name] + $this->calculator->summarise($days);
            }
        }

        return $lines;
    }

    private function hash(array $lines): string
    {
        // Names and departments may be corrected without changing anybody's attendance.
        return hash('sha256', json_encode([$this->settings->targetHundredths(), array_map(fn ($l) => array_diff_key($l, array_flip(['name', 'employee_number', 'department'])), $lines)]));
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
