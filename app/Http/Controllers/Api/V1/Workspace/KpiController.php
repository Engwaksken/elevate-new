<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\StaffKpi;
use App\Models\User;
use App\Services\StaffKpiService;
use App\Support\ExecutiveKpis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * KPIs in the app: staff plan their own and send them for approval, supervisors
 * approve them, and supervisors, HR and administrators set KPIs for staff.
 * Same rules as the website (StaffKpiController, StaffKpiManagementController).
 */
class KpiController extends Controller
{
    public function __construct(private StaffKpiService $kpis)
    {
    }

    /* ------------------------------------------------------------- my KPIs */

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $employee = Employee::where('user_id', $user->id)->first();
        $contract = $employee ? $this->kpis->contractFor($employee) : null;
        $kpis = $employee ? $this->kpis->kpis($employee, $contract) : collect();

        return response()->json([
            'has_staff_record' => (bool) $employee,
            // The Executive Director's KPIs go to the Board Chair and are private to the two of them.
            'board_approval' => ExecutiveKpis::isPrivate($employee),
            'can_submit' => $kpis->contains(fn (StaffKpi $kpi) => $kpi->isEditableByOwner()),
            'can_manage_staff' => $this->kpis->canManageStaffTargets($user),
            'to_review' => $this->kpis->pendingTeamReviews($user)->map(fn ($rows) => [
                'employee_id' => $rows->first()->employee_id,
                'name' => $rows->first()->employee?->user?->name,
                'kpis' => $rows->map(fn (StaffKpi $kpi) => $this->kpi($kpi))->values(),
            ])->values(),
        ] + $this->plan($contract, $kpis));
    }

    public function store(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        $contract = $this->kpis->contractFor($employee);

        $kpi = StaffKpi::create($request->validate(StaffKpi::rules()) + [
            'employee_id' => $employee->id,
            'employment_contract_id' => $contract?->id,
            'status' => 'draft',
            'position' => $employee->kpis()->where('employment_contract_id', $contract?->id)->count(),
        ]);

        return response()->json(['message' => 'KPI added. Submit your KPIs when the set is ready.', 'kpi' => $this->kpi($kpi)], 201);
    }

    public function update(Request $request, StaffKpi $kpi): JsonResponse
    {
        abort_unless($kpi->employee_id === $this->employee($request)->id, 403);

        // An approved KPI keeps its agreed values until the change is approved.
        $backToDraft = $kpi->status === 'submitted';
        $change = $this->kpis->changeOwn($request->user(), $kpi, $request->validate(StaffKpi::rules($kpi)), $this->reason($request));

        return response()->json([
            'message' => $change ? 'Change sent for approval. Your KPI stays as it is until then.' : ($backToDraft ? 'KPI updated and moved back to draft. Submit it again for approval.' : 'KPI updated.'),
            'kpi' => $this->kpi($kpi),
        ]);
    }

    public function destroy(Request $request, StaffKpi $kpi): JsonResponse
    {
        abort_unless($kpi->employee_id === $this->employee($request)->id, 403);
        abort_if($kpi->status === 'approved', 403, 'An approved KPI can only be removed by your supervisor or HR.');
        $kpi->delete();

        return response()->json(['message' => 'KPI removed.']);
    }

    public function submit(Request $request): JsonResponse
    {
        $employee = $this->employee($request);
        $count = $this->kpis->submit($employee, $this->kpis->contractFor($employee));

        return response()->json(['message' => $count.' '.Str::plural('KPI', $count).' sent to '.(ExecutiveKpis::isPrivate($employee) ? 'the Board Chair' : 'your supervisor').' for approval.']);
    }

    public function review(Request $request, Employee $employee): JsonResponse
    {
        $data = $request->validate([
            'kpi_ids' => ['required', 'array', 'min:1'],
            'kpi_ids.*' => ['integer'],
            'decision' => ['required', 'in:approve,return'],
            'review_comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $count = $this->kpis->review($request->user(), $employee, $data['kpi_ids'], $data['decision'], $data['review_comment'] ?? null);

        return response()->json(['message' => $count.' '.Str::plural('KPI', $count).($data['decision'] === 'approve' ? ' approved.' : ' returned for changes.')]);
    }

    /* ---------------------------------------------------------- staff KPIs */

    public function staff(Request $request): JsonResponse
    {
        abort_unless($this->kpis->canManageStaffTargets($request->user()), 403);
        $search = trim((string) $request->string('search'));

        $staff = $this->kpis->manageableEmployeesQuery($request->user())
            ->with(['user', 'position'])
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                ->where('employee_number', 'like', "%{$search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))))
            ->orderBy(User::select('name')->whereColumn('users.id', 'employees.user_id')->limit(1))
            ->paginate(25);

        return response()->json($staff->through(function (Employee $employee) {
            $kpis = $this->kpis->kpis($employee, $this->kpis->contractFor($employee));

            return [
                'id' => $employee->id,
                'name' => $employee->user?->name,
                'position' => $employee->position?->title ?? $employee->employee_number,
                'kpis' => $kpis->count(),
                'approved' => $kpis->where('status', 'approved')->count(),
                'submitted' => $kpis->where('status', 'submitted')->count(),
                'total_weight' => (float) $kpis->sum('weight'),
            ];
        }));
    }

    public function staffShow(Request $request, Employee $employee): JsonResponse
    {
        $this->authorizeFor($request, $employee);
        $contract = $this->kpis->contractFor($employee);

        return response()->json([
            'employee' => ['id' => $employee->id, 'name' => $employee->user?->name],
        ] + $this->plan($contract, $this->kpis->kpis($employee, $contract)));
    }

    public function staffStore(Request $request, Employee $employee): JsonResponse
    {
        $this->authorizeFor($request, $employee);
        $data = $request->validate(StaffKpi::rules());
        $contract = $this->kpis->contractFor($employee);
        $kpi = new StaffKpi([
            'employment_contract_id' => $contract?->id,
            'position' => $employee->kpis()->where('employment_contract_id', $contract?->id)->count(),
        ]);
        $this->kpis->setForStaff($request->user(), $employee, $kpi, $data);

        return response()->json(['message' => 'KPI set and approved.', 'kpi' => $this->kpi($kpi)], 201);
    }

    public function staffUpdate(Request $request, StaffKpi $kpi): JsonResponse
    {
        $this->authorizeFor($request, $kpi->employee);
        $change = $this->kpis->setForStaff($request->user(), $kpi->employee, $kpi, $request->validate(StaffKpi::rules($kpi)), $this->reason($request));

        return response()->json(['message' => $change ? 'Change sent to the staff member to agree. The KPI stays as it is until then.' : 'KPI saved and approved.', 'kpi' => $this->kpi($kpi)]);
    }

    public function staffDestroy(Request $request, StaffKpi $kpi): JsonResponse
    {
        $this->authorizeFor($request, $kpi->employee);
        $change = $this->kpis->removeForStaff($request->user(), $kpi, $this->reason($request));

        return response()->json(['message' => $change ? 'Removal sent to the staff member to agree. The KPI stays until then.' : 'KPI removed.']);
    }

    /* ------------------------------------------------------------- helpers */

    private function plan(?EmploymentContract $contract, $kpis): array
    {
        return [
            'contract' => $contract ? [
                'start_date' => $contract->start_date?->toDateString(),
                'end_date' => $contract->end_date?->toDateString(),
            ] : null,
            'kpis' => $kpis->map(fn (StaffKpi $kpi) => $this->kpi($kpi))->values(),
            'total_weight' => (float) $kpis->sum('weight'),
        ];
    }

    private function kpi(StaffKpi $kpi): array
    {
        return [
            'id' => $kpi->id,
            'kra' => $kpi->kra,
            'title' => $kpi->title,
            'description' => $kpi->description,
            'measurement_method' => $kpi->measurement_method,
            'target' => $kpi->target,
            'unit' => $kpi->unit,
            'weight' => (float) $kpi->weight,
            'status' => $kpi->status,
            'review_comment' => $kpi->review_comment,
            'target_value' => $kpi->target_value === null ? null : (float) $kpi->target_value,
            'achieved_value' => $kpi->achieved_value === null ? null : (float) $kpi->achieved_value,
            'milestones' => $kpi->milestones,
            'deliverable' => $kpi->activity?->label(),
            'objective' => $kpi->objective()?->label(),
            'change_pending' => $kpi->changes->contains('status', 'pending'),
        ];
    }

    /** App versions before the change requests do not ask for a reason. */
    private function reason(Request $request): string
    {
        return $request->string('reason')->trim()->limit(2000, '')->toString() ?: 'Changed in the app; no reason given.';
    }

    private function employee(Request $request): Employee
    {
        return Employee::where('user_id', $request->user()->id)->firstOr(
            fn () => abort(403, 'HR has not set up your employee record yet.')
        );
    }

    private function authorizeFor(Request $request, Employee $employee): void
    {
        abort_unless($this->kpis->canSetKpisFor($request->user(), $employee), 403);
    }
}
