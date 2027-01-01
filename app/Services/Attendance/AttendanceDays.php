<?php

namespace App\Services\Attendance;

use App\Models\AttendanceAdjustment;
use App\Models\AttendanceCorrection;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditService;
use App\Services\UserNotificationService;
use App\Support\AttendanceAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Corrections staff ask for and the decisions HR records. The device's times are never changed. */
class AttendanceDays
{
    /** What staff can ask for: only HR records an absence. */
    public const REQUEST_KINDS = ['times' => 'I forgot to clock, or the time is wrong', 'present' => 'I was at work but the device did not work', 'fieldwork' => 'I was on fieldwork', 'travel' => 'I was on official travel', 'excused' => 'Something else'];

    public const RULES = ['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'start_time' => ['nullable', 'required_if:kind,times', 'date_format:H:i'], 'end_time' => ['nullable', 'required_if:kind,times', 'date_format:H:i', 'different:start_time'], 'reason' => ['required', 'string', 'min:5', 'max:1000']];

    public function __construct(private AttendanceCalculator $calculator, private AuditService $audit, private UserNotificationService $notifications) {}

    public function request(Employee $employee, array $data): AttendanceCorrection
    {
        return DB::transaction(function () use ($employee, $data) {
            Employee::whereKey($employee->id)->lockForUpdate()->first();
            if (AttendanceCorrection::where('employee_id', $employee->id)->whereDate('date', $data['date'])->where('status', 'pending')->exists()) {
                $this->fail('date', 'You already asked for a correction of this day. HR has not answered yet.');
            }
            $correction = AttendanceCorrection::create(['employee_id' => $employee->id, 'status' => 'pending'] + $this->clean($data));
            $this->audit->log('attendance', 'correction_requested', $correction, [], $correction->only(['date', 'kind']));
            $managers = User::where('status', 'active')->where('id', '!=', $employee->user_id)->whereHas('roles.permissions', fn ($q) => $q->where('slug', 'attendance.manage'))->get();
            $this->notifications->sendToMany($managers, 'attendance', 'Attendance correction to decide', 'A staff member asked for an attendance correction.', route('admin.hr.attendance.corrections'));

            return $correction;
        });
    }

    public function decide(AttendanceCorrection $correction, User $user, bool $accept, ?string $note): void
    {
        DB::transaction(function () use ($correction, $user, $accept, $note) {
            $correction = AttendanceCorrection::with('employee.user')->lockForUpdate()->findOrFail($correction->id);
            if ($correction->status !== 'pending') {
                $this->fail('decision', 'This request was already decided.');
            }
            $this->ensureNotOwn($correction->employee, $user);
            if (! $accept && blank($note)) {
                $this->fail('note', 'Say why you decline it.');
            }
            $correction->update(['status' => $accept ? 'accepted' : 'declined', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);
            if ($accept) {
                $this->store($correction->employee, $user, ['date' => $correction->date->toDateString()] + $correction->only(['kind', 'start_time', 'end_time', 'reason']), $correction->id);
            }
            $this->audit->log('attendance', $accept ? 'correction_accepted' : 'correction_declined', $correction, ['status' => 'pending'], ['status' => $correction->status]);
            if ($correction->employee->user) {
                $this->notifications->send($correction->employee->user, 'attendance', 'Your attendance correction was '.$correction->status, 'For '.$correction->date->format('d M Y').'.', route('staff.attendance.index', ['month' => $correction->date->format('Y-m')]));
            }
        });
    }

    public function adjust(Employee $employee, User $user, array $data): AttendanceAdjustment
    {
        $this->ensureNotOwn($employee, $user);

        return DB::transaction(fn () => $this->store($employee, $user, $data));
    }

    public function revoke(AttendanceAdjustment $adjustment, User $user): void
    {
        $this->ensureNotOwn($adjustment->employee, $user);
        if (AttendanceAdjustment::whereKey($adjustment->id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoked_by' => $user->id])) {
            $this->audit->log('attendance', 'day_correction_revoked', $adjustment, $adjustment->only(['date', 'kind', 'start_time', 'end_time']), []);
        }
    }

    private function store(Employee $employee, User $user, array $data, ?int $correctionId = null): AttendanceAdjustment
    {
        Employee::whereKey($employee->id)->lockForUpdate()->first();
        $date = CarbonImmutable::parse($data['date'])->startOfDay();
        $before = $this->calculator->days(Employee::whereKey($employee->id)->get(), $date, $date)[$employee->id][$date->toDateString()];
        // One decision per day counts; the earlier one stays on record.
        AttendanceAdjustment::where('employee_id', $employee->id)->whereDate('date', $date)->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoked_by' => $user->id]);
        $adjustment = AttendanceAdjustment::create(['employee_id' => $employee->id, 'original' => $before, 'attendance_correction_id' => $correctionId, 'created_by' => $user->id] + $this->clean($data));
        $this->audit->log('attendance', 'day_corrected', $adjustment, $before, $adjustment->only(['date', 'kind', 'start_time', 'end_time']));

        return $adjustment;
    }

    private function clean(array $data): array
    {
        $timed = $data['kind'] === 'times';

        return ['date' => $data['date'], 'kind' => $data['kind'], 'start_time' => $timed ? $data['start_time'] : null, 'end_time' => $timed ? $data['end_time'] : null, 'reason' => $data['reason']];
    }

    private function ensureNotOwn(Employee $employee, User $user): void
    {
        abort_unless(AttendanceAccess::manages($user), 403);
        if ((int) $employee->user_id === (int) $user->id) {
            $this->fail('decision', 'You cannot correct your own attendance. Ask someone else who manages attendance.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
