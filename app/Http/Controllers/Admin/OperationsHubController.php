<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Department;
use App\Models\OperationsRecord;
use App\Models\OperationsSnapshot;
use App\Models\Task;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Services\Operations\OperationsCalendarService;
use App\Services\Operations\OperationsKpiService;
use App\Services\Planning\PerformanceOverview;
use App\Support\OperationsAccess;
use App\Support\ReportFile;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The three levels of the operations dashboard (daily, management, Board) and the calendar. All read the same records. */
class OperationsHubController extends Controller
{
    public function __construct(private OperationsKpiService $kpis, private PerformanceOverview $performance) {}

    /** Daily: the work in front of this person. */
    public function daily(Request $request)
    {
        $user = $request->user();
        if (OperationsAccess::boardOnly($user)) {
            return redirect()->route('admin.operations.board');
        }

        $records = OperationsRecord::visibleTo($user)->with(['owner:id,name', 'branch:id,name'])
            ->where(fn ($q) => $q->open()->orWhere('status', 'completed')->orWhereDate('closed_at', today()))->orderBy('due_date')->limit(500)->get();
        $mine = fn ($r) => (int) $r->owner_user_id === (int) $user->id;
        $decide = $records->filter(fn ($r) => $r->canDecide($user) || $r->canVerify($user));
        $tasks = Task::open()->where('assigned_to', $user->id)->whereNotNull('due_date')->whereDate('due_date', '<=', today()->addDays(7))->orderBy('due_date')->limit(50)->get();

        $queue = $records->filter(fn ($r) => $mine($r) || $decide->contains('id', $r->id) || ($r->isOpen() && $r->due_date->lte(today()->addDays(7))) || (int) $r->requester_user_id === (int) $user->id)
            ->reject(fn ($r) => $r->status === 'closed')
            ->map(fn ($r) => ['ref' => $r->reference, 'title' => $r->title, 'type' => $r->category, 'who' => $r->owner?->name ?? 'Not assigned', 'due' => $r->due_date, 'status' => $r->statusLabel(), 'overdue' => $r->isOverdue(), 'url' => route('admin.operations.records.show', $r)])
            ->concat($tasks->map(fn ($t) => ['ref' => 'TASK-'.$t->id, 'title' => $t->title, 'type' => 'My task', 'who' => $user->name, 'due' => $t->due_date, 'status' => $t->isOverdue() ? 'Overdue' : ucfirst(str_replace('_', ' ', $t->status)), 'overdue' => $t->isOverdue(), 'url' => route('staff.tasks.index')]))
            ->sortBy('due')->values();

        return view('admin.operations.daily', [
            'queue' => $queue,
            'stats' => [
                'open' => $records->filter(fn ($r) => $r->isOpen() && $mine($r))->count() + Task::open()->where('assigned_to', $user->id)->count(),
                'today' => $queue->filter(fn ($r) => $r['due']->isToday())->count(),
                'overdue' => $queue->where('overdue', true)->count(),
                'decide' => $decide->count(),
                'done' => $records->filter(fn ($r) => $r->completed_at?->isToday())->count(),
            ],
        ] + OperationsRecordController::formData($user));
    }

    /** Management: KPIs against target for a month or quarter, with a branch comparison. */
    public function management(Request $request)
    {
        abort_unless(OperationsAccess::manages($request->user()), 403);
        $period = $request->query('period') === 'quarter' ? 'quarter' : 'month';
        $month = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? (string) $request->query('month') : now()->format('Y-m');
        $start = CarbonImmutable::createFromFormat('!Y-m', $month);
        [$from, $to] = $period === 'quarter' ? OperationsSnapshot::range($start->year, $start->quarter) : [$start->startOfMonth(), $start->endOfMonth()];
        $branch = Branch::find($request->integer('branch'));
        $department = Department::find($request->integer('department'));
        $metrics = $this->kpis->metrics($from, $to, $branch?->id, $department?->id);
        $label = $period === 'quarter' ? "Quarter {$start->quarter}, {$start->year}" : $start->format('F Y');

        $data = [
            'metrics' => $metrics, 'label' => $label, 'period' => $period, 'month' => $month, 'branch' => $branch, 'department' => $department, 'refreshed' => now(),
            'compare' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($b) => $this->counts($b->name, OperationsRecord::where('branch_id', $b->id), $b->id))
                ->push($this->counts('No branch set', OperationsRecord::whereNull('branch_id'), null))->filter(fn ($r) => $r['total'] > 0)->values(),
            'overdue' => OperationsRecord::overdue()->with(['owner:id,name', 'branch:id,name'])->when($branch, fn ($q) => $q->where('branch_id', $branch->id))
                ->when($department, fn ($q) => $q->where('department_id', $department->id))->orderBy('due_date')->limit(15)->get(),
        ];
        if ($request->query('export') === 'pdf') {
            return Pdf::loadView('admin.operations.pack-pdf', $data + ['title' => 'Operations management pack', 'snapshot' => null])->setPaper('a4')->download('operations-pack-'.$from->format('Y-m').'.pdf');
        }

        return view('admin.operations.management', $data + [
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Board: approved quarterly snapshots. Managers also see the one being prepared. */
    public function board(Request $request)
    {
        $user = $request->user();
        abort_unless(OperationsAccess::seesBoard($user), 403);
        $manages = OperationsAccess::manages($user);
        $available = OperationsSnapshot::when(! $manages, fn ($q) => $q->whereNotNull('approved_at'))->orderByDesc('year')->orderByDesc('quarter')->get(['id', 'year', 'quarter', 'approved_at']);
        $id = $request->integer('snapshot') ?: $available->first()?->id;
        abort_if($request->integer('snapshot') && ! $available->contains('id', $id), 404);
        $snapshot = $id ? OperationsSnapshot::with(['preparer:id,name', 'approver:id,name'])->find($id) : null;

        if ($snapshot && $request->query('export') === 'xlsx') {
            $table = ['title' => 'Operations', 'note' => null, 'columns' => ['Measure' => false, 'Actual' => false, 'Target' => false, 'Basis' => false], 'total' => null,
                'rows' => array_map(fn ($m) => [$m['label'], OperationsKpiService::show($m), OperationsKpiService::show($m, 'target'), $m['detail']], $snapshot->metrics)];
            $text = ['title' => 'Key matters and decisions', 'note' => null, 'columns' => ['Part' => false, 'Text' => false], 'rows' => [['Key matters', $snapshot->highlights ?: 'Nothing added.'], ['Decisions needed from the Board', $snapshot->decisions ?: 'None.']], 'total' => null];
            $report = PerformanceOverview::report($snapshot->overview ?? ['cards' => [], 'sections' => []], [$text], $snapshot->approved_at ? 'Approved on '.$snapshot->approved_at->format('d M Y') : 'DRAFT, not approved');

            return ReportFile::download('xlsx', 'Board performance report', $snapshot->label(), ['sections' => [...$report['sections'], $table]] + $report);
        }
        if ($snapshot && $request->query('export') === 'pdf') {
            return Pdf::loadView('admin.operations.pack-pdf', ['title' => 'Board performance report', 'overview' => $snapshot->overview, 'label' => $snapshot->label(), 'metrics' => $snapshot->metrics, 'snapshot' => $snapshot, 'refreshed' => $snapshot->calculated_at, 'branch' => null, 'department' => null, 'overdue' => collect(), 'compare' => collect()])
                ->setPaper('a4')->download("operations-board-{$snapshot->year}-q{$snapshot->quarter}.pdf");
        }

        return view('admin.operations.board', [
            'available' => $available, 'snapshot' => $snapshot, 'manages' => $manages,
            'before' => collect(($previous = $snapshot?->previous())?->metrics ?? [])->keyBy('key'),
            'beforeCards' => collect($previous?->overview['cards'] ?? [])->keyBy('key'),
            'canApprove' => $snapshot && OperationsAccess::canApproveSnapshot($user, $snapshot),
        ]);
    }

    /** Works the quarter's figures out again and saves them with the notes, until the snapshot is approved. */
    public function prepare(Request $request)
    {
        abort_unless(OperationsAccess::manages($request->user()), 403);
        $data = $request->validate([
            'year' => ['required', 'integer', 'between:2020,'.now()->year], 'quarter' => ['required', 'integer', 'between:1,4'],
            'highlights' => ['nullable', 'string', 'max:10000'], 'decisions' => ['nullable', 'string', 'max:10000'],
        ]);
        [$from, $to] = OperationsSnapshot::range((int) $data['year'], (int) $data['quarter']);
        if ($from->isFuture()) {
            return back()->withErrors(['quarter' => 'That quarter has not started.'])->withInput();
        }
        $snapshot = OperationsSnapshot::firstOrNew(['year' => $data['year'], 'quarter' => $data['quarter']]);
        abort_if($snapshot->approved_at, 422, 'An approved snapshot cannot be changed.');
        // The Board sees totals only, so no links to the records are kept.
        $metrics = array_map(fn ($m) => ['url' => null] + $m, $this->kpis->metrics($from, $to));
        $snapshot->fill(['metrics' => $metrics, 'overview' => $this->performance->board((int) $data['year'], $to->isFuture() ? now() : $to), 'calculated_at' => now(), 'prepared_by' => $request->user()->id]);
        foreach (['highlights', 'decisions'] as $field) {
            if ($request->has($field)) {
                $snapshot->{$field} = $data[$field] ?? null;
            }
        }
        $snapshot->save();

        return redirect()->route('admin.operations.board', ['snapshot' => $snapshot->id])->with('success', $snapshot->label().' saved as a draft. The Executive Director approves it for the Board.');
    }

    public function approve(Request $request, OperationsSnapshot $snapshot, NotificationDispatcher $notifications)
    {
        abort_unless(OperationsAccess::canApproveSnapshot($request->user(), $snapshot), 403, 'Whoever prepared a snapshot cannot approve it.');
        [, $to] = OperationsSnapshot::range($snapshot->year, $snapshot->quarter);
        if ($snapshot->calculated_at?->lte($to)) {
            return back()->withErrors(['snapshot' => 'These figures were worked out before the quarter ended. Prepare it again after '.$to->format('d M Y').', then approve.']);
        }
        $snapshot->update(['approved_by' => $request->user()->id, 'approved_at' => now()]);
        $notifications->notifyMany(OperationsAccess::withRoles(['board-member', 'board-chair']), 'operations_snapshot', 'Board report: '.$snapshot->label(), 'The approved performance figures for the quarter are ready to read.', route('admin.operations.board', ['snapshot' => $snapshot->id], false));

        return back()->with('success', 'Snapshot approved and shared with the Board.');
    }

    public function calendar(Request $request, OperationsCalendarService $calendar)
    {
        abort_if(OperationsAccess::boardOnly($request->user()), 403);
        $data = $request->validate(['days' => ['nullable', Rule::in(['30', '60', '90'])], 'module' => ['nullable', Rule::in(OperationsCalendarService::MODULES)]]);
        $days = (int) ($data['days'] ?? 30);
        $entries = $calendar->entries($request->user(), $days);
        $modules = $entries->countBy('module');
        $shown = $entries->when($data['module'] ?? null, fn ($c, $m) => $c->where('module', $m));

        return view('admin.operations.calendar', [
            'days' => $days, 'module' => $data['module'] ?? null, 'modules' => $modules,
            'entries' => $shown,
            'stats' => [
                'total' => $shown->count(),
                'overdue' => $shown->where('overdue', true)->count(),
                'week' => $shown->where('overdue', false)->filter(fn ($e) => $e['date']->lte(today()->addDays(7)->endOfDay()))->count(),
                'modules' => $shown->pluck('module')->unique()->count(),
            ],
        ]);
    }

    private function counts(string $name, $query, ?int $id): array
    {
        return ['name' => $name, 'id' => $id, 'total' => (clone $query)->whereNotIn('status', ['cancelled', 'rejected'])->count(),
            'open' => (clone $query)->open()->count(), 'overdue' => (clone $query)->overdue()->count(), 'check' => (clone $query)->where('status', 'completed')->count()];
    }
}
