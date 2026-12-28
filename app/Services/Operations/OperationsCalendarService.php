<?php

namespace App\Services\Operations;

use App\Models\Activity;
use App\Models\Asset;
use App\Models\EmploymentContract;
use App\Models\OperationsRecord;
use App\Models\PurchaseOrder;
use App\Models\Risk;
use App\Models\StaffMeeting;
use App\Models\Task;
use App\Models\User;
use App\Support\OperationsAccess;
use Illuminate\Support\Collection;

/** Due dates from every operations module, each shown only to people who may open its source record. */
final class OperationsCalendarService
{
    public const MODULES = ['Administration', 'Compliance', 'Actions', 'IT', 'Meetings', 'Risks', 'Workplan', 'My tasks', 'Procurement', 'Human resources', 'Assets'];

    private const KIND_MODULES = ['admin' => 'Administration', 'obligation' => 'Compliance', 'action' => 'Actions', 'it' => 'IT'];

    /** @return Collection<int, array{date:\Carbon\CarbonInterface,module:string,title:string,person:?string,url:string,overdue:bool}> */
    public function entries(User $user, int $days): Collection
    {
        // Overdue work from the last 90 days stays on the calendar.
        [$from, $to] = [today()->subDays(90)->toDateString(), today()->addDays($days)->toDateString()];
        $due = fn ($query, string $column) => $query->whereDate($column, '>=', $from)->whereDate($column, '<=', $to)->orderBy($column)->limit(300)->get();
        $rows = collect();
        $add = fn ($date, $module, $title, $person, $url) => $rows->push(['date' => $date, 'module' => $module, 'title' => $title, 'person' => $person, 'url' => $url, 'overdue' => $date->copy()->startOfDay()->lt(today())]);

        foreach ($due(OperationsRecord::visibleTo($user)->open()->with('owner:id,name'), 'due_date') as $r) {
            $add($r->due_date, self::KIND_MODULES[$r->kind], "{$r->reference} {$r->title}", $r->owner?->name, route('admin.operations.records.show', $r));
        }
        foreach (StaffMeeting::visibleTo($user)->upcoming()->whereDate('starts_at', '<=', $to)->with('chair:id,name')->orderBy('starts_at')->get() as $m) {
            $add($m->starts_at, 'Meetings', $m->title, $m->chair?->name, route('admin.meetings.show', $m));
        }
        $risks = Risk::active()->with('owner:id,name')->when(! OperationsAccess::manages($user), fn ($q) => $q->where('owner_user_id', $user->id));
        foreach ($due($risks, 'review_date') as $r) {
            $add($r->review_date, 'Risks', "Review {$r->reference} {$r->title}", $r->owner?->name, route('admin.risks.index', ['search' => $r->reference]));
        }
        foreach ($due(Task::open()->where('assigned_to', $user->id), 'due_date') as $t) {
            $add($t->due_date, 'My tasks', $t->title, $user->name, route('staff.tasks.index'));
        }
        if ($user->hasPermission('workplans.view')) {
            foreach ($due(Activity::with(['responsible:id,name', 'workplan:id,level'])->whereNotIn('status', ['completed', 'cancelled']), 'end_date') as $a) {
                $add($a->end_date, 'Workplan', $a->title, $a->responsible?->name, $a->workplan?->isPlanning() ? route('admin.planning.workplans.show', $a->workplan_id) : route('admin.workplans.index'));
            }
        }
        if ($user->hasPermission('procurement.view')) {
            foreach ($due(PurchaseOrder::with('supplier:id,name')->whereNotIn('status', ['received', 'closed', 'cancelled']), 'expected_delivery_date') as $o) {
                $add($o->expected_delivery_date, 'Procurement', "Delivery of {$o->po_number}", $o->supplier?->name, route('admin.procurement.purchase-orders.index'));
            }
        }
        if ($user->hasPermission('hr.view')) {
            foreach ($due(EmploymentContract::with('employee.user')->where('status', 'active'), 'end_date') as $c) {
                $add($c->end_date, 'Human resources', 'Contract ends: '.($c->employee?->user?->name ?? 'staff member'), null, $c->employee ? route('admin.hr.employees.show', $c->employee) : route('admin.hr.dashboard'));
            }
        }
        if ($user->hasPermission('assets.view')) {
            foreach (Asset::whereNotIn('status', ['retired', 'disposed', 'lost'])->whereBetween('warranty_end_date', [today()->toDateString(), $to])->limit(200)->get() as $a) {
                $add($a->warranty_end_date, 'Assets', "Warranty ends: {$a->asset_code} {$a->description}", null, route('admin.assets.index', ['search' => $a->asset_code]));
            }
        }

        return $rows->sortBy(fn ($r) => $r['date']->format('Y-m-d H:i').$r['title'])->values();
    }
}
