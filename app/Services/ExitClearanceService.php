<?php
namespace App\Services;

use App\Models\Department;
use App\Models\ExitClearance;
use App\Models\Role;
use App\Models\StaffExit;
use App\Models\User;
use App\Support\LeaveApprovalAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Exit clearance route: each chosen department in turn (its head signs and
 * passes it on), then the Programs Lead gives the final sign-off.
 */
class ExitClearanceService
{
    public const PROGRAMS_LEAD_AREA = 'Programs Lead';
    public const PROGRAMS_LEAD_ROLE = 'programs-lead';

    public function __construct(private StaffExitNotifier $notifier)
    {
    }

    /** Older fixed checklist, kept for exits started before clearance routes. */
    public function createDefaultClearances(StaffExit $exit): void
    {
        foreach (['Supervisor','HR','Operations','Finance','IT','Assets / Stores','Programme / Project'] as $area) {
            $exit->clearances()->firstOrCreate(['clearance_area'=>$area],['status'=>'pending']);
        }
    }

    /**
     * Build the route from the departments HR chose (in that order) and the
     * Programs Lead. Call advance() afterwards to alert the first person.
     *
     * @param  array<int>  $departmentIds
     */
    public function createRoute(StaffExit $exit, array $departmentIds, ?int $programsLeadId): void
    {
        $departments = Department::whereIn('id', $departmentIds)->get()->keyBy('id');

        DB::transaction(function () use ($exit, $departmentIds, $departments, $programsLeadId) {
            $position = 0;
            foreach (array_values(array_unique(array_map('intval', $departmentIds))) as $id) {
                $department = $departments[$id] ?? null;
                if (! $department) {
                    continue;
                }
                $exit->clearances()->create([
                    'clearance_area' => $department->name,
                    'department_id' => $department->id,
                    'responsible_user_id' => $department->head_user_id,
                    'position' => ++$position,
                    'status' => 'pending',
                ]);
            }

            $exit->clearances()->create([
                'clearance_area' => self::PROGRAMS_LEAD_AREA,
                'responsible_user_id' => $programsLeadId,
                'position' => ++$position,
                'status' => 'pending',
            ]);
        });
        // The caller sends the "exit started" notice, then calls advance() to alert the first department.
    }

    /** Sign a clearance (by its head, or by HR on their behalf) and pass the exit on. */
    public function sign(ExitClearance $clearance, User $user, ?string $signedName, ?string $remarks): ExitClearance
    {
        $clearance->update([
            'status' => 'cleared',
            'remarks' => $remarks,
            'signed_name' => $signedName ?: $user->name,
            'cleared_at' => now(),
            'cleared_by' => $user->id,
        ]);

        $exit = $clearance->staffExit()->first();
        $this->notifier->cleared($exit, $clearance);
        $this->advance($exit->fresh());

        return $clearance;
    }

    /** The department head flags a problem (e.g. unreturned items): HR is told; the route waits. */
    public function flag(ExitClearance $clearance, User $user, string $issue): void
    {
        $clearance->update(['status' => 'blocked', 'remarks' => $issue]);
        $this->notifier->flagged($clearance->staffExit()->first(), $clearance, $user, $issue);
    }

    /** Tell whoever's turn it now is, once. */
    public function advance(StaffExit $exit): void
    {
        if ($exit->status === 'completed') {
            return;
        }
        $current = $exit->currentClearance();
        if (! $current || $current->notified_at) {
            return;
        }

        $current->forceFill(['notified_at' => now()])->save();
        $this->notifier->clearanceTurn($exit, $current);
    }

    public function isCurrent(ExitClearance $clearance): bool
    {
        $exit = $clearance->staffExit()->with('clearances')->first();

        return $exit && $exit->status !== 'completed' && $exit->currentClearance()?->id === $clearance->id;
    }

    /** The responsible person signs their own step; HR may sign any step on someone's behalf. */
    public function canSign(User $user, ExitClearance $clearance): bool
    {
        if ($clearance->status === 'cleared') {
            return false;
        }
        if (LeaveApprovalAccess::isHr($user)) {
            return true;
        }

        return (int) $clearance->responsible_user_id === (int) $user->id && $this->isCurrent($clearance);
    }

    /**
     * What still stops HR completing the exit, e.g. "Finance (waiting for Jane Doe)".
     *
     * @return array<int, string>
     */
    public function outstanding(StaffExit $exit): array
    {
        $exit->loadMissing(['clearances.responsible', 'handoverItems']);

        return $exit->clearances->where('status', '!=', 'cleared')
            ->map(fn (ExitClearance $c) => $c->clearance_area.($c->status === 'blocked'
                ? ' (on hold'.($c->remarks ? ': '.$c->remarks : '').')'
                : ' (waiting for '.($c->responsible?->name ?? 'HR').')'))
            ->concat($exit->handoverItems->where('status', '!=', 'completed')->map(fn ($i) => 'Handover: '.$i->title))
            ->values()->all();
    }

    /** Active users with the Programs Lead role (first is the default final signatory). */
    public function programsLeads(): Collection
    {
        return User::query()->where('status', 'active')
            ->whereHas('roles', fn ($r) => $r->where('slug', self::PROGRAMS_LEAD_ROLE))
            ->orderBy('name')->get();
    }
}
