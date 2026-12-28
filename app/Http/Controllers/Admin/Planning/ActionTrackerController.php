<?php

namespace App\Http\Controllers\Admin\Planning;

use App\Http\Controllers\Admin\OperationsRecordController;
use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\OperationsRecord;
use App\Models\User;
use App\Support\OperationsAccess;
use App\Support\PlanningAccess;
use Illuminate\Http\Request;

/** Management Action Tracker: the actions of the operations register, with their decision and the deliverable they serve. */
class ActionTrackerController extends Controller
{
    use ExportsTables;

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(PlanningAccess::opens($user) && ! OperationsAccess::boardOnly($user), 403);
        $status = (string) $request->query('status', 'open');
        $all = fn () => OperationsRecord::visibleTo($user)->where('kind', 'action');
        $query = $all()->with(['owner:id,name', 'department:id,name', 'deliverable.workplan', 'meeting:id,title', 'events'])
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when(isset(OperationsRecord::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when($request->filled('department'), fn ($q) => $q->where('department_id', $request->integer('department')))
            ->when($request->filled('owner'), fn ($q) => $q->where('owner_user_id', $request->integer('owner')))
            ->when($request->filled('deliverable'), fn ($q) => $q->where('activity_id', $request->integer('deliverable')))
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('reference', 'like', "%{$s}%")->orWhere('decision', 'like', "%{$s}%")->orWhere('source', 'like', "%{$s}%")))
            ->orderBy('due_date')->orderBy('id');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Management Action Tracker', $query, [
                'Reference' => 'reference', 'Action' => 'title', 'Decision' => 'decision', 'Source' => fn ($r) => $r->source ?: $r->category, 'Work plan deliverable' => fn ($r) => $r->deliverable?->label(),
                'Department' => 'department.name', 'Owner' => 'owner.name', 'Priority' => fn ($r) => OperationsRecord::PRIORITIES[$r->priority] ?? $r->priority, 'Due' => fn ($r) => $r->due_date->format('d M Y'),
                'Status' => fn ($r) => $r->statusLabel(), 'Latest update' => fn ($r) => self::latest($r), 'Closed' => fn ($r) => $r->closed_at?->format('d M Y'),
            ]);
        }
        $closed = $all()->where('status', 'closed')->whereYear('closed_at', now()->year)->get(['id', 'completed_at', 'due_date']);

        return view('admin.planning.actions', [
            'actions' => $query->paginate(25)->withQueryString(), 'status' => $status,
            'owners' => User::whereIn('id', $all()->select('owner_user_id'))->orderBy('name')->get(['id', 'name']),
            'figures' => ['open' => $all()->open()->count(), 'overdue' => $all()->overdue()->count(), 'check' => $all()->where('status', 'completed')->count(), 'closed' => $closed->count(),
                'onTime' => $closed->filter(fn ($r) => $r->completed_at && $r->completed_at->toDateString() <= $r->due_date->toDateString())->count()],
        ] + ['kinds' => OperationsRecordController::canCreate($user, 'action') ? ['action'] : []] + OperationsRecordController::formData($user));
    }

    /** The last thing written on the action, whoever wrote it. */
    public static function latest(OperationsRecord $record): ?string
    {
        $event = $record->events->first(fn ($e) => $e->user_id && filled($e->note));

        return $event ? $event->created_at->format('d M').': '.$event->note : null;
    }
}
