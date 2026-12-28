<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Staff\WeeklyReportController as Web;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Models\WeeklyReportItem;
use App\Services\StaffTaskService;
use App\Services\WeeklyReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Weekly plans and reports in the app: my own, and my team's to review. Same rules as the website
 * (WeeklyReportService). The app saves one activity at a time.
 */
class WeeklyReportController extends Controller
{
    public function __construct(private WeeklyReportService $reports) {}

    public function index(Request $request, StaffTaskService $tasks): JsonResponse
    {
        $user = $request->user();
        abort_unless(WeeklyReportService::ready(), 404);
        $monday = $this->monday($request);
        $report = $this->reports->find($user, $monday);
        $figures = fn (?array $p) => $p ? ['target' => $p['target'], 'achieved' => $p['achieved']] : null;

        return response()->json([
            'report' => $this->report($report, $user),
            'reviewers' => $this->reports->reviewersOf($user)->pluck('name')->join(', '),
            'targets' => $this->reports->targets($user, $monday)->map(fn ($row) => [
                'title' => $row['kpi']->title, 'unit' => $row['kpi']->unit, 'month' => $figures($row['overview']['month']), 'quarter' => $figures($row['overview']['quarter']),
                'overall' => $figures($row['overview']), 'percent' => $row['overview']['percent'],
            ])->values(),
            'kpis' => $tasks->linkableKpis([$user->id])->map(fn ($k) => ['key' => $k['key'], 'title' => $k['title'], 'kra' => $k['kra']])->values(),
            'can_review' => $this->reports->reviewedUserIds($user)->isNotEmpty(),
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        abort_unless(WeeklyReportService::ready(), 404);
        [$monday, $texts, $rows, $files] = WeeklyReportService::input($request);
        $report = $this->reports->save($request->user(), $monday, $texts, $rows, $files);

        return response()->json(['message' => 'Saved.', 'report' => $this->report($report, $request->user())]);
    }

    public function submit(Request $request): JsonResponse
    {
        abort_unless(WeeklyReportService::ready(), 404);
        $user = $request->user();
        $request->validate(['week' => WeeklyReportService::RULES['week']]);
        $report = $this->reports->fillFromTasks($user, $this->monday($request));
        $this->reports->submit($user, $report);

        return response()->json(['message' => 'Weekly report submitted to '.$this->reports->reviewersOf($user)->pluck('name')->join(', ').'.']);
    }

    public function withdraw(Request $request, WeeklyReport $report): JsonResponse
    {
        $this->reports->withdraw($request->user(), $report);

        return response()->json(['message' => 'Report taken back. Submit it again when it is ready.']);
    }

    public function show(Request $request, WeeklyReport $report): JsonResponse
    {
        abort_unless($this->reports->canView($request->user(), $report), 403, 'You cannot open this report.');
        $report->load(['items.staffKpi', 'items.task.staffKpi', 'user:id,name', 'reviewer:id,name']);

        return response()->json(['report' => $this->report($report, $request->user())]);
    }

    public function review(Request $request, WeeklyReport $report): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:accept,return'], 'review_comment' => ['nullable', 'string', 'max:2000']]);
        $this->reports->review($request->user(), $report, $data['decision'] === 'accept', $data['review_comment'] ?? null);

        return response()->json(['message' => $data['decision'] === 'accept' ? 'Report accepted. Its results now count towards the KPIs.' : 'Report returned for changes.']);
    }

    public function team(Request $request): JsonResponse
    {
        abort_unless(WeeklyReportService::ready(), 404);
        $ids = $this->reports->reviewedUserIds($request->user());
        abort_if($ids->isEmpty(), 403, 'Only supervisors review weekly reports.');
        $monday = $this->monday($request);

        return response()->json($this->week($monday) + [
            'people' => $this->reports->statusList($ids, $monday)->map(fn ($row) => [
                'name' => $row['employee']->user->name, 'state' => $row['state'], 'state_label' => Web::STATES[$row['state']], 'late' => $row['late'],
                // A draft stays with its writer.
                'report_id' => $row['report'] && $row['report']->status !== 'draft' ? $row['report']->id : null,
            ])->values(),
            'older' => $this->reports->waitingElsewhere($ids, $monday)->map(fn ($r) => ['report_id' => $r->id, 'name' => $r->user?->name, 'range' => $r->range()])->values(),
        ]);
    }

    private function monday(Request $request): Carbon
    {
        return WeeklyReportService::monday(is_string($request->input('week')) ? $request->input('week') : null);
    }

    private function week(Carbon $monday): array
    {
        return ['week' => $monday->toDateString(), 'range' => (new WeeklyReport(['week_start' => $monday->toDateString()]))->range(), 'due' => WeeklyReport::friday($monday)->toDateString(), 'future' => $monday->isFuture()];
    }

    private function report(WeeklyReport $report, User $user): array
    {
        $mine = (int) $report->user_id === (int) $user->id;

        return $this->week($report->week_start) + $report->only(['id', 'status', 'priorities', 'challenges', 'solutions', 'support_needed', 'review_comment']) + [
            'status_label' => WeeklyReport::STATUSES[$report->status], 'name' => $report->user?->name, 'mine' => $mine,
            'editable' => $mine && $report->isEditable(), 'late' => $report->isLate(),
            'submitted_at' => $report->submitted_at?->toIso8601String(), 'reviewer' => $report->reviewer?->name,
            'can_accept' => $report->status === 'submitted' && $this->reports->canReview($user, $report),
            'can_return' => in_array($report->status, ['submitted', 'accepted'], true) && $this->reports->canReview($user, $report),
            'items' => ($mine ? $this->reports->rows($report) : $report->items->where('left_out', false))->map(fn ($item) => $this->item($item, $report, $user))->values(),
        ];
    }

    private function item(WeeklyReportItem $item, WeeklyReport $report, User $user): array
    {
        $open = $report->isEditable();
        $task = $item->task;
        $kpi = ($open ? $task?->staffKpi : null) ?? $item->staffKpi;
        $number = fn ($value) => $value === null ? null : (float) $value;

        return $item->only(['task_id', 'deliverable', 'achievement', 'evidence', 'evidence_name']) + [
            'title' => $open && $task ? $task->title : $item->title,
            'saved' => $item->exists,
            // Work passed to somebody else stays in the report but is no longer this person's to change.
            'editable' => $open && $task && (int) $task->assigned_to === (int) $user->id,
            'left_out' => (bool) $item->left_out,
            'status' => $status = WeeklyReportService::shownStatus($open && $task ? $task->status : $item->task_status),
            'status_label' => WeeklyReportService::TASK_STATUSES[$status],
            'due_date' => $task?->due_date?->toDateString(),
            'estimated_hours' => $number($item->estimated_hours), 'achieved_value' => $number($item->achieved_value),
            'kpi' => $kpi?->title, 'unit' => $kpi?->unit,
            'countable' => $kpi && $kpi->status === 'approved' && $kpi->target_value !== null,
            'result_label' => $kpi?->target_type === 'level' ? 'Latest figure' : 'Result this week',
            'evidence_path' => $item->exists && $item->evidence_path ? route('staff.weekly.evidence', $item, false) : null,
        ];
    }
}
