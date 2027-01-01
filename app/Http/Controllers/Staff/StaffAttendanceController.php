<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\AttendanceAdvisory;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceReportLine;
use App\Models\Employee;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\AttendanceDays;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A staff member's own attendance, messages and correction requests. */
class StaffAttendanceController extends Controller
{
    use ExportsTables;

    public function index(Request $request, AttendanceCalculator $calculator)
    {
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = CarbonImmutable::parse(($data['month'] ?? now()->format('Y-m')).'-01');
        $employee = Employee::where('user_id', $request->user()->id)->first();
        $days = $employee ? $calculator->days(Employee::whereKey($employee->id)->get(), $month, $month->endOfMonth()->startOfDay())[$employee->id] : [];
        if ($employee && $format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'My attendance '.$month->format('F Y'), collect($days)->map(fn ($d, $date) => $d + ['date' => $date])->values(), [
                'Date' => fn ($d) => CarbonImmutable::parse($d['date'])->format('D d M Y'), 'In' => fn ($d) => $d['in'], 'Out' => fn ($d) => $d['out'], 'Hours' => fn ($d) => sprintf('%d:%02d', intdiv($d['worked'], 60), $d['worked'] % 60), 'Result' => fn ($d) => AttendanceCalculator::LABELS[$d['status']],
            ], ['Month' => $month->format('F Y')]);
        }
        $messages = $employee ? AttendanceAdvisory::with('report')->where('employee_id', $employee->id)->delivered()->latest('id')->get() : collect();
        AttendanceAdvisory::whereKey($messages->whereNull('read_at')->pluck('id')->all())->update(['read_at' => now()]);

        return view('staff.attendance.index', [
            'employee' => $employee, 'month' => $month, 'days' => $days, 'summary' => $employee ? $calculator->summarise($days) : null, 'messages' => $messages,
            'history' => $employee ? AttendanceReportLine::with('report')->where('employee_id', $employee->id)->whereHas('report', fn ($q) => $q->where('status', 'released'))->get()->sortByDesc('report.period_start')->take(30) : collect(),
            'corrections' => $employee ? AttendanceCorrection::where('employee_id', $employee->id)->latest('id')->limit(30)->get() : collect(),
        ]);
    }

    public function store(Request $request, AttendanceDays $days)
    {
        $employee = Employee::where('user_id', $request->user()->id)->firstOrFail();
        $days->request($employee, $request->validate(['kind' => ['required', Rule::in(array_keys(AttendanceDays::REQUEST_KINDS))]] + AttendanceDays::RULES));

        return back()->with('success', 'Your request was sent to HR.');
    }
}
