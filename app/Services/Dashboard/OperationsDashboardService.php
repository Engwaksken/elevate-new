<?php

namespace App\Services\Dashboard;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AssetDisposal;
use App\Models\AssetMaintenance;
use App\Models\BudgetLine;
use App\Models\Event;
use App\Models\HrPolicyAssignment;
use App\Models\StaffComplaint;
use App\Models\User;
use App\Services\Finance\BudgetBalance;
use App\Services\HR\HrComplianceService;
use App\Support\ComplaintAccess;
use App\Support\FinanceAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Figures for the Administration, Compliance & Risks and Assets dashboards. All of them come
 * from existing records; a person only gets the figures whose pages their permissions open.
 */
final class OperationsDashboardService
{
    public const ASSETS_GONE = ['retired', 'disposed', 'lost'];

    public function __construct(private HrComplianceService $hr, private BudgetBalance $balance) {}

    /** Approvals, people and support for the day-to-day running of the office. */
    public function administration(User $user): array
    {
        $today = today()->toDateString();
        $approvedLeave = fn ($q) => $q->where('leave_requests.status', 'hr_approved');
        $openTickets = fn ($q) => $q->where('status', '!=', 'resolved');

        return [
            'approvals' => $this->allowed($user, [
                ['Leave requests to decide', 'fa-calendar-minus', 'admin.hr.leave.index', ['hr.view', 'leave.view'], fn () => DB::table('leave_requests')->whereIn('status', ['pending', 'submitted', 'supervisor_approved'])->count()],
                ['Purchase requests to approve', 'fa-stamp', 'admin.procurement.requests.index', ['procurement.view'], fn () => DB::table('purchase_requests')->where('status', 'submitted')->count()],
                ['Requisitions to decide', 'fa-file-invoice-dollar', 'admin.finance.requisitions.index', ['finance.view', 'finance.manage', 'finance.approve'], fn () => DB::table('finance_requisitions')->whereIn('status', ['submitted', 'reviewed'])->count()],
                ['Concept notes to review', 'fa-file-signature', 'admin.finance.concept-notes.index', ['concept_notes.approve', 'finance.view', 'finance.manage', 'finance.approve'], fn () => DB::table('concept_notes')->where('status', 'submitted')->count()],
                ['Workplans to approve', 'fa-list-check', 'admin.workplans.index', ['workplans.view'], fn () => DB::table('workplans')->whereIn('status', ['submitted', 'under_review'])->count()],
            ]),
            'figures' => $this->allowed($user, [
                ['Active employees', 'fa-id-badge', 'admin.hr.employees.index', ['hr.view', 'employees.view'], fn () => DB::table('employees')->where('status', '!=', 'exited')->count()],
                ['On leave today', 'fa-person-walking-luggage', 'admin.hr.leave.index', ['hr.view', 'leave.view'], fn () => $approvedLeave(DB::table('leave_requests'))->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->count()],
                ['Open IT tickets', 'fa-headset', 'it-support.tickets.index', [], fn () => $openTickets(DB::table('it_support_tickets'))->count()],
                ['Tickets nobody has taken', 'fa-inbox', 'it-support.tickets.index', [], fn () => $openTickets(DB::table('it_support_tickets'))->whereNull('assignee_id')->count()],
                ['Events this month', 'fa-calendar-days', 'admin.events.index', [], fn () => Event::whereBetween('starts_at', [now()->startOfMonth(), now()->endOfMonth()])->count()],
            ]),
            'events' => Event::where('starts_at', '>=', now()->startOfDay())->orderBy('starts_at')->limit(6)->get(['id', 'title', 'starts_at']),
            'leave' => $user->hasAnyPermission(['hr.view', 'leave.view'])
                ? $approvedLeave(DB::table('leave_requests'))->join('employees', 'employees.id', '=', 'leave_requests.employee_id')->join('users', 'users.id', '=', 'employees.user_id')
                    ->whereDate('leave_requests.end_date', '>=', $today)->whereDate('leave_requests.start_date', '<=', today()->addDays(14)->toDateString())
                    ->orderBy('leave_requests.start_date')->limit(8)->get(['users.name', 'leave_requests.start_date', 'leave_requests.end_date'])
                : null,
        ];
    }

    /** Staff compliance, and the risks that show up in the records with how serious each one is. */
    public function compliance(User $user): array
    {
        $today = today()->toDateString();
        $soon = today()->addDays(60)->toDateString();
        $hrView = $user->hasPermission('hr.view');
        $staff = $hrView ? $this->hr->summary() : collect();
        $outstanding = $staff->filter(fn ($r) => $r['documents'] + $r['policies'] > 0)->sortByDesc(fn ($r) => $r['documents'] + $r['policies'])->values();

        $contracts = fn () => DB::table('employment_contracts')->where('status', 'active')->whereNotNull('end_date');
        $hr = ['hr.view'];
        $finance = ['finance.view', 'finance.manage', 'finance.approve'];
        $lines = FinanceAccess::canView($user) ? $this->budgetLines() : collect();

        $risks = $this->allowed($user, [
            ['Staff contracts already ended but still active', 'People', 'admin.hr.employees.index', ['hr.view'], fn () => $contracts()->whereDate('end_date', '<', $today)->count(), 'high'],
            ['Staff contracts ending in 60 days', 'People', 'admin.hr.employees.index', $hr, fn () => $contracts()->whereBetween('end_date', [$today, $soon])->count(), 'medium'],
            ['Policies past their signing date', 'Compliance', 'admin.hr.compliance.index', $hr, fn () => HrPolicyAssignment::whereNull('acknowledged_at')->whereDate('due_date', '<', $today)
                ->whereHas('user', fn ($q) => $q->where('status', 'active'))->whereHas('policy', fn ($q) => $q->where('is_active', true)->where('requires_acknowledgement', true))->count(), 'high'],
            ['Staff missing required documents', 'Compliance', 'admin.hr.compliance.index', $hr, fn () => $staff->filter(fn ($r) => $r['documents'] > 0)->count(), 'medium'],
            ['Budget lines overspent or overcommitted', 'Finance', 'admin.finance.reports.budget-vs-actual', $finance, fn () => $lines->filter(fn ($p) => $p['available'] < 0)->count(), 'high'],
            ['Budget lines with 10% or less left', 'Finance', 'admin.finance.reports.budget-vs-actual', $finance, fn () => $lines->filter(fn ($p) => $p['budget'] > 0 && $p['available'] >= 0 && $p['available'] <= $p['budget'] * 0.1)->count(), 'medium'],
            ['Suppliers paid without a receipt', 'Finance', 'admin.finance.vouchers.index', $finance, fn () => DB::table('payment_vouchers')->where('status', 'paid')->whereNotNull('supplier_id')->whereNull('payroll_run_id')->whereNull('receipt_recorded_at')->count(), 'medium'],
            ['Deliveries overdue', 'Procurement', 'admin.procurement.purchase-orders.index', ['procurement.view'], fn () => DB::table('purchase_orders')->whereNotIn('status', ['received', 'closed', 'cancelled'])->whereDate('expected_delivery_date', '<', $today)->count(), 'high'],
            ['Activities past their end date', 'Programmes', 'admin.workplans.index', ['workplans.view'], fn () => DB::table('activities')->whereNotIn('status', ['completed', 'cancelled'])->whereDate('end_date', '<', $today)->count(), 'medium'],
            ['Assets recorded as lost', 'Assets', 'admin.assets.index', ['assets.view'], fn () => Asset::where('status', 'lost')->count(), 'high', ['status' => 'lost']],
            ['Assets overdue for return', 'Assets', 'admin.assets.dashboard', ['assets.view'], fn () => $this->overdueAssignments()->count(), 'medium'],
        ]);

        // Complaints are confidential: only the people who handle them see that there are any.
        if ($recipients = ComplaintAccess::recipientsFor($user)) {
            $risks[] = ['label' => 'Staff complaints still open', 'icon' => 'People', 'url' => route('staff.complaints.inbox'), 'level' => 'high',
                'value' => StaffComplaint::whereIn('recipient', $recipients)->whereIn('status', ['submitted', 'in_review'])->count()];
        }

        $order = ['high' => 0, 'medium' => 1];
        $found = collect($risks)->filter(fn ($r) => $r['value'] > 0)->sortBy([fn ($a, $b) => $order[$a['level']] <=> $order[$b['level']], fn ($a, $b) => $b['value'] <=> $a['value']])->values();

        return [
            'risks' => $found,
            'clear' => collect($risks)->where('value', 0)->pluck('label')->values(),
            'checked' => count($risks),
            'staff' => $hrView ? ['total' => $staff->count(), 'compliant' => $staff->count() - $outstanding->count(),
                'review' => DB::table('staff_documents')->where('status', 'submitted')->count()] : null,
            'outstanding' => $outstanding->take(10),
            'outstandingCount' => $outstanding->count(),
        ];
    }

    /** The asset register at a glance: value, state, what is overdue and what needs a decision. */
    public function assets(): array
    {
        $today = today();
        $held = fn () => Asset::whereNotIn('status', self::ASSETS_GONE);
        $names = DB::table('asset_categories')->pluck('name', 'id');

        return [
            'total' => $held()->count(),
            'value' => $held()->whereNotNull('purchase_price')->groupBy('currency')->selectRaw('currency, sum(purchase_price) as total')->orderBy('currency')->pluck('total', 'currency')->all(),
            'unpriced' => $held()->whereNull('purchase_price')->count(),
            'statuses' => Asset::groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status')->all(),
            'categories' => $held()->groupBy('asset_category_id')->selectRaw('asset_category_id, count(*) as total')->orderByDesc('total')->get()
                ->map(fn ($r) => ['name' => $names[$r->asset_category_id] ?? 'No category', 'total' => (int) $r->total]),
            'overdueCount' => $this->overdueAssignments()->count(),
            'overdue' => $this->overdueAssignments()->with(['asset:id,asset_code,description', 'assignedTo:id,name'])->orderBy('expected_return_date')->limit(10)->get(),
            'maintenanceCount' => AssetMaintenance::whereIn('status', ['reported', 'in_progress'])->count(),
            'maintenance' => AssetMaintenance::with('asset:id,asset_code,description')->whereIn('status', ['reported', 'in_progress'])->orderBy('reported_date')->limit(10)->get(),
            'disposals' => AssetDisposal::where('status', 'requested')->count(),
            'warranties' => $held()->whereBetween('warranty_end_date', [$today->toDateString(), $today->copy()->addDays(60)->toDateString()])->orderBy('warranty_end_date')->get(['id', 'asset_code', 'description', 'warranty_end_date']),
        ];
    }

    private function overdueAssignments()
    {
        return AssetAssignment::where('status', 'active')->whereNull('returned_date')->whereDate('expected_return_date', '<', today());
    }

    private function budgetLines(): Collection
    {
        return collect($this->balance->lines(BudgetLine::get(['id', 'amount'])));
    }

    /**
     * Keeps and counts only the rows the person may open.
     *
     * @param  list<array>  $rows  [label, icon or area, route, any of these permissions, count, level?, route parameters?]
     */
    private function allowed(User $user, array $rows): array
    {
        $kept = array_filter($rows, fn ($r) => $r[3] === [] || $user->hasAnyPermission($r[3]));

        return array_values(array_map(fn ($r) => [
            'label' => $r[0], 'icon' => $r[1], 'url' => route($r[2], $r[6] ?? []), 'value' => (int) $r[4](), 'level' => $r[5] ?? null,
        ], $kept));
    }
}
