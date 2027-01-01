<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Concerns\OpensRecordDialogs;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use App\Services\StaffTaskService;
use App\Services\WeeklyReportService;
use App\Services\WeeklyTaskReportService;
use App\Support\ExecutiveKpis;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/** Weekly work plan and report: my own, my team's to review, and who has reported. */
class WeeklyReportController extends Controller
{
    use ExportsTables;
    use OpensRecordDialogs;

    public const STATES = WeeklyReport::STATUSES + ['overdue' => 'Overdue', 'leave' => 'On leave'];

    /** The colour of each state. */
    public const CHIPS = ['accepted' => 'approved', 'submitted' => 'pending', 'returned' => 'cancelled', 'overdue' => 'cancelled', 'leave' => 'in_progress', 'draft' => 'draft'];

    public function __construct(private WeeklyReportService $reports) {}

    /** My weeks. With ?week= the report of that week is open over them. */
    public function index(Request $request)
    {
        $week = $request->query('week');

        return is_string($week) && $week !== '' ? $this->mine($request, WeeklyReportService::monday($week)) : $this->mine($request);
    }

    /** The list of my weeks, with the report of $monday open over it. The list page asks for the dialog alone. */
    private function mine(Request $request, ?Carbon $monday = null)
    {
        $user = $request->user();
        abort_unless($user->isStaff() && WeeklyReportService::ready(), 404);
        $data = [];
        if ($monday) {
            $report = $this->reports->find($user, $monday);
            $data = [
                'monday' => $monday, 'report' => $report, 'items' => $this->reports->rows($report), 'canReview' => false,
                'targets' => $this->reports->targets($user, $monday),
                'linkable' => $report->isEditable() ? app(StaffTaskService::class)->linkableKpis([$user->id]) : [],
                'reviewers' => $this->reports->reviewersOf($user)->pluck('name')->join(', '),
            ];
        }
        $dialog = $monday ? ($data['report']->isEditable() ? 'staff.weekly.form' : 'staff.weekly.show') : null;
        if ($dialog && $this->wantsDialogOnly($request)) {
            return view($dialog, $data);
        }
        $weeks = $this->reports->weeksOf($user);
        $page = max(1, $request->integer('page', 1));
        $sent = $weeks->filter(fn ($w) => $w['report']?->submitted_at !== null);

        return view('staff.weekly.index', [
            'dialog' => $dialog, 'dialogData' => $data,
            'weeks' => new LengthAwarePaginator($weeks->forPage($page, 12)->values(), $weeks->count(), 12, $page, ['path' => route('staff.weekly.index')]),
            'current' => $weeks->first(fn ($w) => $w['monday']->isSameDay(WeeklyReportService::monday(null))),
            'stats' => $weeks->countBy('state'), 'sent' => $sent->count(), 'onTime' => $sent->where('late', false)->count(),
            'reviews' => $this->reports->reviewedUserIds($user)->isNotEmpty(), 'seesStatus' => $this->reports->seesStatus($user),
        ]);
    }

    public function save(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isStaff() && WeeklyReportService::ready(), 404);
        [$monday, $texts, $rows, $files] = WeeklyReportService::input($request);
        $report = $this->reports->save($user, $monday, $texts, $rows, $files);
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

        return redirect()->route('staff.weekly.index')->with('success', 'Weekly report submitted to '.$this->reports->reviewersOf($user)->pluck('name')->join(', ').'.');
    }

    public function withdraw(Request $request, WeeklyReport $report)
    {
        $this->reports->withdraw($request->user(), $report);

        return redirect()->route('staff.weekly.index', ['week' => $report->week_start->toDateString()])->with('success', 'Report taken back. Submit it again when it is ready.');
    }

    /** One report over its list: my weeks when it is mine, otherwise the reports I review. */
    public function show(Request $request, WeeklyReport $report)
    {
        abort_unless($this->reports->canView($request->user(), $report), 403);
        if ((int) $report->user_id === (int) $request->user()->id) {
            return $this->mine($request, $report->week_start);
        }
        $report->load(['items.staffKpi', 'user:id,name', 'reviewer:id,name']);
        $data = ['report' => $report, 'items' => $report->items->where('left_out', false), 'canReview' => true, 'targets' => collect()];

        return $this->wantsDialogOnly($request) ? view('staff.weekly.show', $data)
            : $this->listing($request, $this->reports->reviewedUserIds($request->user()), 'team', $report->week_start, 'staff.weekly.show', $data);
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
        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Weekly report status '.$monday->format('d M Y'), $this->reports->statusList($ids, $monday), [
                'Staff member' => fn ($r) => $r['employee']->user->name, 'Department' => fn ($r) => $r['employee']->department?->name, 'Supervisor' => fn ($r) => $r['employee']->supervisor?->name,
                'Status' => fn ($r) => self::STATES[$r['state']], 'Submitted' => fn ($r) => $r['report']?->submitted_at?->format('d M Y H:i'), 'Late' => fn ($r) => $r['late'] ? 'Yes' : '',
            ], ['Week' => $monday->format('d M Y')]);
        }

        return $this->listing($request, $ids, $page, $monday);
    }

    private function listing(Request $request, $ids, string $page, Carbon $monday, ?string $dialog = null, array $data = [])
    {
        return view('staff.weekly.team', ['page' => $page, 'monday' => $monday, 'rows' => $this->reports->statusList($ids, $monday), 'dialog' => $dialog, 'dialogData' => $data, 'reviews' => $this->reports->reviewedUserIds($request->user())->isNotEmpty(), 'seesStatus' => $this->reports->seesStatus($request->user()),
            // Reports of earlier weeks still waiting for this reviewer.
            'older' => $page === 'team' ? $this->reports->waitingElsewhere($ids, $monday) : collect()]);
    }

    public function evidence(Request $request, WeeklyReportItem $item)
    {
        abort_unless($this->reports->canView($request->user(), $item->report), 403);
        if ($more = $item->furtherFile($request->query('more'))) {
            return $more->send();
        }
        abort_unless($item->evidence_path && Storage::disk('local')->exists($item->evidence_path), 404);

        return Storage::disk('local')->download($item->evidence_path, $item->evidence_name);
    }

    public function pdf(Request $request, WeeklyReport $report, WeeklyTaskReportService $pdf)
    {
        abort_unless($this->reports->canView($request->user(), $report), 403);

        return response($pdf->pdf($report->user, $report->week_start), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename='.$pdf->filename($report->user, $report->week_start)]);
    }
}
