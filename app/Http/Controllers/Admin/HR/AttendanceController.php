<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\AttendanceAdjustment;
use App\Models\AttendanceAdvisory;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceImport;
use App\Models\AttendancePunch;
use App\Models\AttendanceReport;
use App\Models\AttendanceReportLine;
use App\Models\Employee;
use App\Services\Attendance\AdvisoryService;
use App\Services\Attendance\AttendanceCalculator;
use App\Services\Attendance\AttendanceDays;
use App\Services\Attendance\AttendanceReports;
use App\Support\AttendanceAccess;
use App\Support\LeaveApprovalAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Attendance reports, corrections and messages. Who sees what: App\Support\AttendanceAccess. */
class AttendanceController extends Controller
{
    use ExportsTables;

    public function __construct(private AttendanceReports $reports) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(AttendanceAccess::opens($user), 403);
        $works = AttendanceAccess::imports($user);
        $search = $this->search($request);
        // Only lines this person may see, also when searching.
        $own = fn ($q) => AttendanceAccess::scope($q, $user)->when($search !== '', fn ($q) => $q->search($search));
        $reports = AttendanceReport::when(! $works, fn ($q) => $q->where('status', 'released'))->when(in_array($request->query('type'), ['weekly', 'monthly'], true), fn ($q) => $q->where('type', $request->query('type')))
            ->when($search !== '', fn ($q) => $q->whereHas('lines', $own))->when($request->query('status') !== 'superseded', fn ($q) => $q->where('status', '!=', 'superseded'))
            ->withCount(['lines' => $own, 'lines as met_count' => fn ($q) => $own($q)->where('outcome', 'met'), 'lines as below_count' => fn ($q) => $own($q)->where('outcome', 'below'), 'lines as provisional_count' => fn ($q) => $own($q)->where('outcome', 'provisional')])
            ->orderByDesc('period_start')->orderBy('type')->orderByDesc('version')->paginate(20)->withQueryString();

        return view('admin.hr.attendance.index', [
            'reports' => $reports, 'search' => $search, 'works' => $works, 'latest' => $works ? AttendanceImport::where('status', '!=', 'discarded')->latest('id')->first() : null,
            'stats' => $works ? [
                'Reports to verify' => AttendanceReport::where('status', 'draft')->count(), 'Reports to release' => AttendanceReport::where('status', 'verified')->count(),
                'Corrections to decide' => AttendanceCorrection::where('status', 'pending')->count(), 'Numbers to match' => AttendancePunch::whereNull('employee_id')->distinct()->count('device_user_id'),
                'Messages not delivered' => AttendanceAdvisory::where('status', 'failed')->count(),
            ] : [],
        ]);
    }

    public function prepare(Request $request)
    {
        abort_unless(AttendanceAccess::imports($request->user()), 403);
        $data = $request->validate(['type' => ['required', 'in:weekly,monthly'], 'date' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:500']]);
        $report = $this->reports->prepare($data['type'], $data['date'], $request->user(), $data['reason'] ?? null);

        return redirect()->route(AttendanceAccess::manages($request->user()) ? 'admin.hr.attendance.reports.show' : 'admin.hr.attendance.index', AttendanceAccess::manages($request->user()) ? $report : [])->with('success', 'The report for '.$report->period().' was prepared.');
    }

    public function show(Request $request, AttendanceReport $report)
    {
        $this->authoriseReport($request, $report);
        $base = fn () => AttendanceAccess::scope(AttendanceReportLine::where('attendance_report_id', $report->id), $request->user());
        $lines = $base()->orderBy('name')->when($this->search($request), fn ($q, $s) => $q->search($s))
            ->when($request->query('department'), fn ($q, $d) => $q->where('department', $d))->when(isset(AttendanceReportLine::OUTCOMES[$request->query('outcome')]), fn ($q) => $q->where('outcome', $request->query('outcome')));
        if ($format = $this->exportFormat($request)) {
            $no = 0;

            return $this->exportTable($format, 'Attendance '.$report->period().' version '.$report->version, $lines, [
                'No.' => function () use (&$no) { return ++$no; }, 'Name' => 'name', 'Staff number' => 'employee_number', 'Department' => 'department', 'Scheduled days' => 'scheduled_days', 'Attended' => 'attended_days', 'Not attended' => 'absent_days', 'Approved absence' => 'approved_days', 'Unresolved' => 'unresolved_days',
                'Late' => 'late_days', 'Left early' => 'early_days', 'Missing clock times' => 'missing_punches', 'Hours worked' => fn ($l) => $l->hours(), 'Attendance' => fn ($l) => $l->result(), 'Result' => fn ($l) => AttendanceReportLine::OUTCOMES[$l->outcome],
            ], ['Report' => AttendanceReport::STATUS_LABELS[$report->status], 'Target' => $report->target.'%'] + array_filter($request->only(['department', 'outcome', 'search'])));
        }
        $all = $base()->get(['department', 'outcome', 'scheduled_days', 'attended_days', 'unresolved_days']);
        $manages = AttendanceAccess::manages($request->user());

        return view('admin.hr.attendance.report', [
            'report' => $report->load('verifier:id,name', 'releaser:id,name'), 'lines' => $lines->paginate(50)->withQueryString(), 'manages' => $manages,
            'departments' => $all->groupBy(fn ($l) => $l->department ?: 'No department')->sortKeys(), 'outcomes' => $all->countBy('outcome'), 'unresolved' => $all->sum('unresolved_days'),
            'outOfDate' => $manages && $report->status === 'draft' && $this->reports->outOfDate($report),
            'advisories' => $manages ? $report->advisories()->with('employee.user:id,name', 'previous')->get()->sortBy('employee.user.name', SORT_NATURAL | SORT_FLAG_CASE)->values() : collect(),
        ]);
    }

    public function verify(Request $request, AttendanceReport $report)
    {
        $this->authoriseManager($request);
        $this->reports->verify($report, $request->user());

        return back()->with('success', 'The report is verified. Check the messages, then release it.');
    }

    public function release(Request $request, AttendanceReport $report)
    {
        $this->authoriseManager($request);
        $this->reports->release($report, $request->user());

        return back()->with('success', 'The report is released. Messages are being sent.');
    }

    /** One person: the days of a month, and their results over time. */
    public function person(Request $request, Employee $employee, AttendanceCalculator $calculator)
    {
        $user = $request->user();
        abort_unless(AttendanceAccess::readsEmployee($user, $employee) && AttendanceAccess::opens($user), 403);
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = CarbonImmutable::parse(($data['month'] ?? now()->format('Y-m')).'-01');
        $manages = AttendanceAccess::manages($user);
        $released = AttendanceReportLine::with('report')->where('employee_id', $employee->id)->whereHas('report', fn ($q) => $q->where('status', 'released'))->get()->sortByDesc('report.period_start')->values();

        return view('admin.hr.attendance.person', [
            'employee' => $employee->load('user:id,name', 'department'), 'month' => $month, 'manages' => $manages, 'history' => $released,
            // Supervisors read released figures; days not verified yet are for those who manage attendance.
            'days' => $manages ? $calculator->days(Employee::whereKey($employee->id)->get(), $month, $month->endOfMonth()->startOfDay())[$employee->id]
                : ($released->first(fn ($l) => $l->report->type === 'monthly' && $l->report->period_start->format('Y-m') === $month->format('Y-m'))?->days ?? []),
            'adjustments' => $manages ? AttendanceAdjustment::with('creator:id,name')->where('employee_id', $employee->id)->whereDate('date', '>=', $month)->whereDate('date', '<=', $month->endOfMonth())->orderBy('date')->orderBy('id')->get() : collect(),
            'advisories' => $manages ? AttendanceAdvisory::with('report')->where('employee_id', $employee->id)->latest('id')->get() : collect(),
        ]);
    }

    public function adjust(Request $request, Employee $employee, AttendanceDays $days)
    {
        $this->authoriseManager($request);
        $days->adjust($employee, $request->user(), $request->validate(['kind' => ['required', Rule::in(array_keys(AttendanceAdjustment::KINDS))]] + AttendanceDays::RULES));

        return back()->with('success', 'The day was corrected. Prepare the report again to include it.');
    }

    public function revoke(Request $request, AttendanceAdjustment $adjustment, AttendanceDays $days)
    {
        $this->authoriseManager($request);
        $days->revoke($adjustment, $request->user());

        return back()->with('success', 'The correction was taken back.');
    }

    private function search(Request $request): string
    {
        return trim((string) ($request->validate(['search' => ['nullable', 'string', 'max:100']])['search'] ?? ''));
    }

    public function corrections(Request $request)
    {
        $this->authoriseManager($request);
        $status = in_array($request->query('status'), ['accepted', 'declined', 'all'], true) ? $request->query('status') : 'pending';

        return view('admin.hr.attendance.corrections', ['status' => $status, 'corrections' => AttendanceCorrection::with('employee.user:id,name', 'decider:id,name')->when($status !== 'all', fn ($q) => $q->where('status', $status))->when($this->search($request), fn ($q, $s) => $q->whereHas('employee', fn ($e) => $e->search($s)))->orderBy(Employee::nameOf('attendance_corrections.employee_id'))->orderByDesc('date')->orderByDesc('id')->paginate(30)->withQueryString()]);
    }

    public function decide(Request $request, AttendanceCorrection $correction, AttendanceDays $days)
    {
        $this->authoriseManager($request);
        $data = $request->validate(['decision' => ['required', 'in:accept,decline'], 'note' => ['nullable', 'string', 'max:1000']]);
        $days->decide($correction, $request->user(), $data['decision'] === 'accept', $data['note'] ?? null);

        return back()->with('success', 'The decision was saved.');
    }

    public function advisory(Request $request, AttendanceAdvisory $advisory, AdvisoryService $advisories)
    {
        $this->authoriseManager($request);
        $data = $request->validate(['action' => ['required', 'in:save,cancel,withdraw,retry'], 'body' => ['nullable', 'required_if:action,save', 'string', 'max:5000'], 'reason' => ['nullable', 'required_if:action,cancel,withdraw', 'string', 'max:500']]);
        $message = match ($data['action']) {
            'save' => [$advisories->edit($advisory, $request->user(), $data['body']), 'The message was saved.'][1],
            'cancel' => [$advisories->cancel($advisory, $request->user(), $data['reason']), 'This message will not be sent.'][1],
            'withdraw' => [$advisories->withdraw($advisory, $data['reason']), 'The message was withdrawn.'][1],
            'retry' => $advisories->retry($advisory) ? 'The message was sent.' : 'The message could still not be delivered.',
        };

        return back()->with('success', $message);
    }

    private function authoriseReport(Request $request, AttendanceReport $report): void
    {
        $user = $request->user();
        $supervises = $report->status === 'released' && $user->isActive() && LeaveApprovalAccess::isSupervisor($user);
        abort_unless(AttendanceAccess::manages($user) || ($report->status === 'released' && AttendanceAccess::viewsAll($user)) || $supervises, 403);
    }

    private function authoriseManager(Request $request): void
    {
        abort_unless(AttendanceAccess::manages($request->user()), 403);
    }
}
