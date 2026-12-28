<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Services\StaffKpiService;
use App\Support\ExecutiveKpis;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The Board Chair's page for the Executive Director's KPIs. Nobody else opens it, administrators included. */
class ExecutiveKpiController extends Controller
{
    public function __invoke(Request $request, StaffKpiService $kpis): View
    {
        abort_unless(ExecutiveKpis::isChair($request->user()), 403);

        $plans = ExecutiveKpis::onlyPrivate(Employee::query())
            ->where('user_id', '!=', $request->user()->id)
            ->with('user')
            ->get()
            ->map(function (Employee $employee) use ($kpis) {
                $all = $kpis->kpis($employee, $contract = $kpis->contractFor($employee));

                return [
                    'employee' => $employee,
                    'contract' => $contract,
                    'waiting' => $all->where('status', 'submitted')->values(),
                    'approved' => $all->where('status', 'approved')->values(),
                    // Drafts stay with the Executive Director until submitted; only the number is shown.
                    'unsent' => $all->whereIn('status', ['draft', 'returned'])->count(),
                ];
            });

        return view('staff.kpis.executive', compact('plans'));
    }
}
