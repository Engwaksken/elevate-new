<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\StaffKpi;
use App\Models\User;
use App\Services\StaffKpiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Supervisors set KPIs for the staff they supervise. No role gives access to anybody else's.
 * Nobody uses these pages for their own KPIs: those go through My KPIs for approval.
 */
class StaffKpiManagementController extends Controller
{
    public function __construct(private StaffKpiService $kpis)
    {
    }

    public function index(Request $request): View
    {
        abort_unless($this->kpis->canManageStaffTargets($request->user()), 403);
        $search = trim((string) $request->string('search'));

        $employees = $this->kpis->manageableEmployeesQuery($request->user())
            ->with(['user', 'supervisor', 'position'])
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('employee_number', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->orderBy(User::select('name')->whereColumn('users.id', 'employees.user_id')->limit(1))
            ->paginate(25)
            ->withQueryString();

        // Count only the KPIs for the contract each person's plan page opens on.
        $employees->getCollection()->each(fn (Employee $employee) => $employee->setRelation(
            'planKpis',
            $this->kpis->kpis($employee, $this->kpis->contractFor($employee))
        ));

        return view('staff.kpis.staff-index', compact('employees', 'search'));
    }

    public function show(Request $request, Employee $employee): View
    {
        $this->authorizeFor($request, $employee);
        $contract = $this->kpis->contractFor($employee, $request->integer('contract') ?: null);

        return view('staff.kpis.staff-show', [
            'employee' => $employee->load(['user', 'supervisor']),
            'contract' => $contract,
            'contracts' => $employee->contracts()->orderByDesc('start_date')->get(),
            'kpis' => $kpis = $this->kpis->kpis($employee, $contract),
            'links' => $this->kpis->linkOptions($employee, $kpis),
            'removedKpis' => $this->kpis->removedKpis($employee, $contract),
        ]);
    }

    public function store(Request $request, Employee $employee): RedirectResponse
    {
        $this->authorizeFor($request, $employee);
        $data = $request->validate(StaffKpi::rules());
        $contract = $request->filled('contract_id')
            ? $employee->contracts()->whereKey($request->integer('contract_id'))->firstOrFail()
            : $this->kpis->contractFor($employee);

        $this->kpis->setForStaff($request->user(), $employee, new StaffKpi([
            'employment_contract_id' => $contract?->id,
            'position' => $employee->kpis()->where('employment_contract_id', $contract?->id)->count(),
        ]), $data);

        return $this->back($employee, $contract?->id, 'KPI set and approved.');
    }

    public function update(Request $request, StaffKpi $kpi): RedirectResponse
    {
        $this->authorizeFor($request, $kpi->employee);
        $change = $this->kpis->setForStaff($request->user(), $kpi->employee, $kpi, $request->validate(StaffKpi::rules($kpi)), $request->string('reason')->limit(2000, '')->toString());
        if ($change) {
            return $this->back($kpi->employee, $kpi->employment_contract_id, 'Change sent to '.($kpi->employee->user?->name ?? 'the staff member').' to agree. The KPI stays as it is until then.');
        }

        return $this->back($kpi->employee, $kpi->employment_contract_id, 'KPI saved and approved. Appraisals already started keep their copy.');
    }

    public function destroy(Request $request, StaffKpi $kpi): RedirectResponse
    {
        $employee = $kpi->employee;
        $this->authorizeFor($request, $employee);
        if ($this->kpis->removeForStaff($request->user(), $kpi, $request->string('reason')->limit(2000, '')->toString())) {
            return $this->back($employee, $kpi->employment_contract_id, 'Removal sent to '.($employee->user?->name ?? 'the staff member').' to agree. The KPI stays until then.');
        }

        return $this->back($employee, $kpi->employment_contract_id, 'KPI removed.');
    }

    private function authorizeFor(Request $request, Employee $employee): void
    {
        abort_unless($this->kpis->canSetKpisFor($request->user(), $employee), 403);
    }

    private function back(Employee $employee, ?int $contractId, string $message): RedirectResponse
    {
        return redirect()
            ->route('staff.kpis.staff.show', array_filter(['employee' => $employee->id, 'contract' => $contractId]))
            ->with('success', $message);
    }
}
