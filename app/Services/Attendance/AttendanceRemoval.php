<?php

namespace App\Services\Attendance;

use App\Models\AttendanceAdjustment;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceIdentity;
use App\Models\AttendanceImport;
use App\Models\AttendanceImportRow;
use App\Models\AttendancePunch;
use App\Models\AttendanceReport;
use App\Models\AttendanceReportLine;
use App\Models\AttendanceScheduleAssignment;
use App\Models\Employee;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Deletes attendance for good: of one person who left, of a number that belongs to nobody, or everything uploaded.
 * Verified and released reports, and the messages sent with them, stay as they were.
 */
class AttendanceRemoval
{
    public function __construct(private AuditService $audit) {}

    /** @return int clock times deleted */
    public function person(Employee $employee): int
    {
        return DB::transaction(function () use ($employee) {
            $employee = Employee::lockForUpdate()->findOrFail($employee->id);
            if ($employee->status !== 'exited') {
                $this->fail('Only the attendance of staff who have left can be deleted. Complete their exit first.');
            }
            $numbers = AttendanceIdentity::where('employee_id', $employee->id)->pluck('device_user_id')->unique()->values()->all();
            $this->deleteRows($numbers, $employee->id);
            $times = AttendancePunch::where('employee_id', $employee->id)->toBase()->delete();
            AttendanceIdentity::where('employee_id', $employee->id)->delete();
            AttendanceAdjustment::where('employee_id', $employee->id)->delete();
            AttendanceCorrection::where('employee_id', $employee->id)->delete();
            AttendanceScheduleAssignment::where('employee_id', $employee->id)->delete();
            AttendanceReportLine::where('employee_id', $employee->id)->whereIn('attendance_report_id', AttendanceReport::where('status', 'draft')->select('id'))->delete();
            $employee->forceFill(['attendance_removed_at' => now()])->save();
            $this->audit->log('attendance', 'person_deleted', $employee, [], ['clock_times' => $times, 'numbers' => $numbers]);

            return $times;
        });
    }

    /** Clock times of a number that belongs to nobody, such as someone who left before numbers were matched. */
    public function number(string $number): int
    {
        return DB::transaction(function () use ($number) {
            $this->deleteRows([$number], null);
            $times = AttendancePunch::where('device_user_id', $number)->whereNull('employee_id')->toBase()->delete();
            if (! $times) {
                $this->fail('No clock times without an owner were found for this number.');
            }
            $this->audit->log('attendance', 'number_deleted', null, [], ['number' => $number, 'clock_times' => $times]);

            return $times;
        });
    }

    /**
     * The chosen clock files with their clock times. A time that is also in another imported file stays, as that file's.
     *
     * @param  array<int, int>  $ids
     * @return array{0: int, 1: int} files and clock times deleted
     */
    public function files(array $ids): array
    {
        [$files, $times, $paths] = DB::transaction(function () use ($ids) {
            $imports = AttendanceImport::whereKey($ids)->where('status', '!=', 'discarded')->lockForUpdate()->get();
            if ($imports->isEmpty()) {
                $this->fail('Choose at least one clock file.');
            }
            $ids = $imports->modelKeys();
            $before = AttendancePunch::count();
            AttendancePunch::whereIn('attendance_import_id', $ids)->toBase()->delete();
            AttendanceImportRow::whereIn('attendance_import_id', $ids)->delete();
            AttendanceImport::whereKey($ids)->delete();

            $identities = AttendanceIdentity::all()->groupBy('device_user_id');
            foreach ($imports->where('status', 'imported')->whereNotNull('period_start') as $gone) {
                $others = AttendanceImport::where('status', 'imported')->whereDate('period_start', '<=', $gone->period_end)->whereDate('period_end', '>=', $gone->period_start)->pluck('id');
                AttendanceImportRow::whereIn('attendance_import_id', $others)->where('status', '!=', 'rejected')->chunkById(300, fn ($rows) => AttendanceImporter::storeTimes($rows, $identities));
            }
            $times = $before - AttendancePunch::count();
            $this->audit->log('attendance', 'files_deleted', null, [], ['files' => $imports->pluck('file_name')->all(), 'clock_times' => $times]);

            return [count($ids), $times, $imports->pluck('path')->filter()->all()];
        });
        Storage::disk('local')->delete($paths);

        return [$files, $times];
    }

    /** Every clock file and clock time. Whose number is whose, corrections, working hours and rules are kept. */
    public function everything(): int
    {
        [$times, $paths] = DB::transaction(function () {
            $paths = AttendanceImport::whereNotNull('path')->pluck('path')->all();
            $files = AttendanceImport::where('status', '!=', 'discarded')->count();
            $times = AttendancePunch::query()->toBase()->delete();
            AttendanceImportRow::query()->delete();
            AttendanceImport::query()->delete();
            AttendanceReport::where('status', 'draft')->delete(); // calculated from what was just deleted
            $this->audit->log('attendance', 'all_uploads_deleted', null, [], ['files' => $files, 'clock_times' => $times]);

            return [$times, $paths];
        });
        Storage::disk('local')->delete($paths);

        return $times;
    }

    /** Rows of imported files whose owner on that day is this person (null: nobody). Files still being checked are left alone. */
    private function deleteRows(array $numbers, ?int $employeeId): void
    {
        $identities = AttendanceIdentity::whereIn('device_user_id', $numbers)->get()->groupBy('device_user_id');
        AttendanceImportRow::whereIn('device_user_id', $numbers)->whereIn('attendance_import_id', AttendanceImport::where('status', 'imported')->select('id'))
            ->chunkById(500, function ($rows) use ($identities, $employeeId) {
                $mine = $rows->filter(function ($row) use ($identities, $employeeId) {
                    $owners = $identities->get($row->device_user_id);
                    if ($at = $row->punches[0]['at'] ?? null) {
                        return AttendanceImporter::owner($owners, $at) === $employeeId;
                    }

                    // No usable time: delete it only if the number never was anybody else's.
                    return ($owners ?? collect())->every(fn ($i) => (int) $i->employee_id === $employeeId);
                });
                AttendanceImportRow::whereKey($mine->modelKeys())->delete();
            });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['removal' => $message]);
    }
}
