<?php

namespace App\Http\Controllers\Admin\Planning;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\PlanChange;
use App\Services\Planning\PlanChangeService;
use App\Support\PlanningAccess;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Changes asked for on approved plans: what waits for a decision, and the history. */
class PlanChangeController extends Controller
{
    use ExportsTables;

    public function __construct(private PlanChangeService $changes) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(PlanningAccess::opensWorkplans($user), 403);
        $status = array_key_exists((string) $request->query('status'), PlanChange::STATUSES) ? (string) $request->query('status') : null;
        // Who may see a change depends on the plan it belongs to, so this is decided per record.
        $visible = $this->changes->planChanges()->when($status, fn ($q) => $q->where('status', $status))->latest('id')->limit(1000)->get()->filter(fn ($c) => $this->changes->canSee($user, $c))->values();

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Plan changes', $visible, [
                'Date' => fn ($c) => $c->created_at->format('d M Y'), 'Change' => fn ($c) => $c->heading(),
                'Old and new values' => fn ($c) => collect($c->rows())->map(fn ($r) => $r['label'].': '.($c->action === 'add' ? '' : $r['old'].' to ').$r['new'])->join('; '),
                'Reason' => 'reason', 'Requested by' => 'requester.name', 'Status' => fn ($c) => PlanChange::STATUSES[$c->status], 'Decided by' => 'decider.name',
                'Decided' => fn ($c) => $c->decided_at?->format('d M Y'), 'Comment' => 'decision_comment',
            ]);
        }
        $page = LengthAwarePaginator::resolveCurrentPage();

        return view('admin.planning.changes', [
            'changes' => (new LengthAwarePaginator($visible->forPage($page, 20)->values(), $visible->count(), 20, $page, ['path' => $request->url()]))->withQueryString(),
            'status' => $status,
            'decidable' => $visible->filter(fn ($c) => $this->changes->canDecide($user, $c))->pluck('id'),
        ]);
    }

    /** Also used from the KPI pages; the service decides who may. */
    public function decide(Request $request, PlanChange $change)
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,decline'], 'decision_comment' => ['nullable', 'string', 'max:2000']]);
        $this->changes->decide($request->user(), $change, $data['decision'] === 'approve', $data['decision_comment'] ?? null);

        return back()->with('success', $data['decision'] === 'approve' ? 'Change approved and applied.' : 'Change declined. Nothing was altered.');
    }

    public function withdraw(Request $request, PlanChange $change)
    {
        $this->changes->withdraw($request->user(), $change);

        return back()->with('success', 'Change withdrawn.');
    }
}
