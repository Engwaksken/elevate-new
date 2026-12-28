<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StaffKpi;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use App\Services\Planning\KpiProgressService;
use App\Services\StaffTaskService;
use App\Services\WeeklyReportService;
use App\Services\WeeklyTaskReportService;
use App\Support\ExecutiveKpis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Weekly work plan and report: my own, my team's to review, and who has reported. */
class WeeklyReportController extends Controller
{
    use ExportsTables;

    public const STATES = WeeklyReport::STATUSES + ['overdue' => 'Overdue', 'leave' => 'On leave'];

    public function __construct(private WeeklyReportService $reports) {}

    public function index(Request $request, KpiProgressService $progress, StaffTaskService $tasks)
    {
        $user = $request->user();
        abort_unless($user->isStaff() && WeeklyReportService::ready(), 404);
        $monday = WeeklyReportService::monday(is_string($request->query('week')) ? $request->query('week') : null);
        $report = $this->reports->find($user, $monday);
        $kpis = StaffKpi::with('employee')->whereHas('employee', fn ($q) => $q->where('user_id', $user->id))->where('status', 'approved')->whereNotNull('target_value')
            ->where(fn ($q) => $q->whereNull('employment_contract_id')->orWhereHas('contract', fn ($c) => $c->whereIn('status', ['active', 'draft'])))->orderBy('position')->get();

        return view('staff.weekly.index', [
            'monday' => $monday, 'report' => $report, 'rows' => $this->reports->rows($report),
            'targets' => $kpis->map(fn ($kpi) => ['kpi' => $kpi, 'overview' => $progress->overview($kpi, WeeklyReport::friday($monday))]),
            'linkable' => $tasks->linkableKpis([$user->id]),
            'reviewers' => $this->reports->reviewersOf($user)->pluck('name')->join(', '),
            'history' => WeeklyReport::where('user_id', $user->id)->orderByDesc('week_start')->limit(12)->get(),
            'reviews' => $this->reports->reviewedUserIds($user)->isNotEmpty(), 'seesStatus' => $this->reports->seesStatus($user),
        ]);
    }

    public function save(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isStaff() && WeeklyReportService::ready(), 404);
        $data = $request->validate([
            'week' => ['required', 'date', 'before_or_equal:'.today()->addWeeks(5)->toDateString()],
            'priorities' => ['nullable', 'string', 'max:5000'], 'challenges' => ['nullable', 'string', 'max:5000'], 'solutions' => ['nullable', 'string', 'max:5000'], 'support_needed' => ['nullable', 'string', 'max:5000'],
            'items' => ['nullable', 'array', 'max:80'],
            'items.*.left_out' => ['nullable', 'boolean'],
            'items.*.task_status' => ['nullable', Rule::in(array_keys(WeeklyReportService::TASK_STATUSES))],
            'items.*.estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:80'],
            'items.*.deliverable' => ['nullable', 'string', 'max:500'],
            'items.*.achievement' => ['nullable', 'string', 'max:5000'],
            'items.*.achieved_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'items.*.evidence' => ['nullable', 'string', 'max:5000'],
            'items.*.file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx,csv', 'max:10240'],
        ], [], ['items.*.estimated_hours' => 'estimated hours', 'items.*.achieved_value' => 'result', 'items.*.file' => 'evidence file', 'items.*.achievement' => 'achievement']);

        $rows = collect($data['items'] ?? [])->map(fn ($row) => collect($row)->except('file')->all())->all();
        $files = collect($data['items'] ?? [])->map(fn ($row) => $row['file'] ?? null)->filter()->all();
        $monday = WeeklyReportService::monday($data['week']);
        $report = $this->reports->save($user, $monday, collect($data)->only(['priorities', 'challenges', 'solutions', 'support_needed'])->all(), $rows, $files);
        $back = redirect()->route('staff.weekly.index', ['week' => $monday->toDateString()]);
        if (! $request->boolean('submit')) {
            return $back->with('success', 'Saved.');
        }
        try {
            $this->reports->submit($user, $report);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // What was typed is kept; only sending it has to wait.
            return $back->withErrors($e->errors());
        }

        return $back->with('success', 'Weekly report submitted to '.$this->reports->reviewersOf($user)->pluck('name')->join(', ').'.');
    }

    public function withdraw(Request $request, WeeklyReport $report)
    {
        $this->reports->withdraw($request->user(), $report);

        return redirect()->route('staff.weekly.index', ['week' => $report->week_start->toDateString()])->with('success', 'Report taken back. Submit it again when it is ready.');
    }

    public function show(Request $request, WeeklyReport $report)
    {
        abort_unless($this->reports->canView($request->user(), $report), 403);
        $report->load(['items.staffKpi', 'user:id,name', 'reviewer:id,name']);

        return view('staff.weekly.show', ['report' => $report, 'items' => $report->items->where('left_out', false), 'canReview' => $this->reports->canReview($request->user(), $report)]);
    }

    public function review(Request $request, WeeklyReport $report)
    {
        $data = $request->validate(['decision' => ['required', 'in:accept,return'], 'review_comment' => ['nullable', 'string', 'max:2000']]);
        $this->reports->review($request->user(), $report, $data['decision'] === 'accept', $data['review_comment'] ?? null);

        return redirect()->route('staff.weekly.team', ['week' => $report->week_start->toDateString()])->with('success', $data['decision'] === 'accept' ? 'Report accepted. Its results now count towards the KPIs.' : 'Report returned for changes.');
    }

    /** Reports I review. */
    public function team(Request $request)
    {
        $ids = $this->reports->reviewedUserIds($request->user());
        abort_if($ids->isEmpty(), 403);

        return $this->overview($request, $ids, 'team');
    }

    /** Submission status only. The Executive Director's report is between them and the Board Chair. */
    public function status(Request $request)
    {
        abort_unless($this->reports->seesStatus($request->user()), 403);

        return $this->overview($request, ExecutiveKpis::withoutPrivate(Employee::query())->whereNotNull('user_id')->pluck('user_id'), 'status');
    }

    private function overview(Request $request, $ids, string $page)
    {
        $monday = WeeklyReportService::monday(is_string($request->query('week')) ? $request->query('week') : null);
        $rows = $this->reports->statusList($ids, $monday);
        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Weekly report status '.$monday->format('d M Y'), $rows, [
                'Staff member' => fn ($r) => $r['employee']->user->name, 'Department' => fn ($r) => $r['employee']->department?->name, 'Supervisor' => fn ($r) => $r['employee']->supervisor?->name,
                'Status' => fn ($r) => self::STATES[$r['state']], 'Submitted' => fn ($r) => $r['report']?->submitted_at?->format('d M Y H:i'), 'Late' => fn ($r) => $r['late'] ? 'Yes' : '',
            ], ['Week' => $monday->format('d M Y')]);
        }

        return view('staff.weekly.team', ['page' => $page, 'monday' => $monday, 'rows' => $rows, 'reviews' => $this->reports->reviewedUserIds($request->user())->isNotEmpty(), 'seesStatus' => $this->reports->seesStatus($request->user()),
            // Reports of earlier weeks still waiting for this reviewer.
            'older' => $page === 'team' ? WeeklyReport::with('user:id,name')->whereIn('user_id', $ids)->where('status', 'submitted')->whereDate('week_start', '!=', $monday->toDateString())->orderBy('week_start')->limit(50)->get() : collect()]);
    }

    public function evidence(Request $request, WeeklyReportItem $item)
    {
        abort_unless($this->reports->canView($request->user(), $item->report), 403);
        abort_unless($item->evidence_path && Storage::disk('local')->exists($item->evidence_path), 404);

        return Storage::disk('local')->download($item->evidence_path, $item->evidence_name);
    }

    public function pdf(Request $request, WeeklyReport $report, WeeklyTaskReportService $pdf)
    {
        abort_unless($this->reports->canView($request->user(), $report), 403);

        return response($pdf->pdf($report->user, $report->week_start), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename='.$pdf->filename($report->user, $report->week_start)]);
    }
}
