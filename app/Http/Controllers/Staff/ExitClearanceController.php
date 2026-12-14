<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ExitClearance;
use App\Services\ExitClearanceService;
use Illuminate\Http\Request;

/**
 * Department heads (and the Programs Lead) sign the exit clearances that
 * reach them, in route order, and pass each exit on to the next department.
 */
class ExitClearanceController extends Controller
{
    public function __construct(private ExitClearanceService $service)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $mine = ExitClearance::with(['staffExit.employee.user', 'staffExit.clearances'])
            ->where('responsible_user_id', $user->id)
            ->whereHas('staffExit', fn ($q) => $q->where('status', '!=', 'completed'))
            ->get();

        return view('staff.exit-clearances.index', [
            'toSign' => $mine->filter(fn ($c) => $c->status !== 'cleared' && $c->staffExit->currentClearance()?->id === $c->id)->values(),
            'upcoming' => $mine->filter(fn ($c) => $c->status !== 'cleared' && $c->staffExit->currentClearance()?->id !== $c->id)->values(),
            'signed' => ExitClearance::with('staffExit.employee.user')
                ->where('cleared_by', $user->id)->where('status', 'cleared')
                ->latest('cleared_at')->limit(20)->get(),
        ]);
    }

    public function sign(Request $request, ExitClearance $clearance)
    {
        abort_unless($this->service->canSign($request->user(), $clearance), 403, 'This clearance is not waiting for your signature.');

        $data = $request->validate([
            'signed_name' => ['required', 'string', 'max:190'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'confirm' => ['accepted'],
        ], ['confirm.accepted' => 'Tick the box to confirm nothing is outstanding.'], ['signed_name' => 'your full name']);

        $this->service->sign($clearance, $request->user(), trim($data['signed_name']), $data['remarks'] ?? null);
        $exit = $clearance->staffExit()->with('clearances')->first();
        $next = $exit->currentClearance();

        return redirect()->route('staff.exit-clearances.index')->with('success', 'Signed. '.($next
            ? "It has gone to {$next->clearance_area} next."
            : 'That was the last signature: HR has been told the clearance is complete.'));
    }

    public function flag(Request $request, ExitClearance $clearance)
    {
        abort_unless($this->service->canSign($request->user(), $clearance), 403, 'This clearance is not waiting for you.');

        $data = $request->validate(['issue' => ['required', 'string', 'max:2000']], [], ['issue' => 'what is outstanding']);
        $this->service->flag($clearance, $request->user(), trim($data['issue']));

        return redirect()->route('staff.exit-clearances.index')->with('success', 'Put on hold. HR and the staff member have been told what is outstanding. Sign it once it is sorted.');
    }
}
