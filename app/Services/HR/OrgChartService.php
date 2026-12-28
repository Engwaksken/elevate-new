<?php

namespace App\Services\HR;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use App\Support\ExecutiveKpis;
use Illuminate\Support\Collection;

/** Builds the organisation chart from the "Supervisor" set on each employee record. */
class OrgChartService
{
    /** Roles that sit above or outside the staff reporting lines. */
    private const BOARD_ROLES = ['board-member', ExecutiveKpis::CHAIR_ROLE];

    /**
     * @return array{tree: list<array>, unplaced: list<array>, total: int}
     *                                                                     Each node: name, title, department, employee_id, children, reports (everyone below).
     */
    public function build(): array
    {
        $employees = Employee::query()
            ->whereNotIn('status', ['exited'])
            ->whereHas('user', fn ($user) => $user->where('user_type', 'staff')->where('status', 'active'))
            ->with(['user:id,name', 'user.roles:id,slug', 'position:id,title'])
            ->get()
            ->keyBy('user_id');
        $departments = Department::pluck('name', 'id');

        // Supervisors without an employee record of their own still head their branch.
        $missing = $employees->pluck('supervisor_user_id')->filter()->unique()->diff($employees->keys());
        $people = User::whereIn('id', $missing)->where('user_type', 'staff')->where('status', 'active')->with('roles:id,slug')->get(['id', 'name'])
            ->mapWithKeys(fn (User $user) => [$user->id => $this->person($user, null, null)])
            ->union($employees->map(fn (Employee $employee) => $this->person($employee->user, $employee, $departments->get($employee->department_id))));

        $children = $people
            ->filter(fn (array $person) => $person['supervisor'] && $person['supervisor'] !== $person['id'] && $people->has($person['supervisor']))
            ->sortBy(fn (array $person) => mb_strtolower($person['name']))
            ->groupBy('supervisor');

        $seen = [];
        $roots = $people->reject(fn (array $person) => $person['supervisor'] && $person['supervisor'] !== $person['id'] && $people->has($person['supervisor']));
        $tree = $roots
            ->filter(fn (array $person) => $children->has($person['id']) || $person['executive'])
            ->sortBy(fn (array $person) => [$person['executive'] || $person['board'] ? 0 : 1, mb_strtolower($person['name'])])
            ->map(function (array $person) use ($children, &$seen) {
                return $this->node($person, $children, $seen);
            })
            ->values()->all();

        // No supervisor and nobody reporting to them, or supervisors set in a circle.
        $unplaced = $people
            ->reject(fn (array $person) => isset($seen[$person['id']]) || $person['board'])
            ->sortBy(fn (array $person) => mb_strtolower($person['name']))
            ->values()->all();

        return ['tree' => $tree, 'unplaced' => $unplaced, 'total' => count($seen) + count($unplaced)];
    }

    private function person(User $user, ?Employee $employee, ?string $department): array
    {
        $roles = $user->roles->pluck('slug');
        $board = $roles->intersect(self::BOARD_ROLES)->isNotEmpty();
        $executive = $roles->contains(ExecutiveKpis::EXECUTIVE_ROLE);

        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'title' => $employee?->position?->title
                ?? ($executive ? 'Executive Director' : ($roles->contains(ExecutiveKpis::CHAIR_ROLE) ? 'Board Chair' : ($board ? 'Board Member' : null))),
            'department' => $department,
            'employee_id' => $employee?->id,
            'supervisor' => (int) $employee?->supervisor_user_id ?: null,
            'executive' => $executive,
            'board' => $board && ! $executive,
        ];
    }

    private function node(array $person, Collection $children, array &$seen): array
    {
        $seen[$person['id']] = true;
        $nodes = [];
        foreach ($children->get($person['id'], collect()) as $child) {
            if (! isset($seen[$child['id']])) {
                $nodes[] = $this->node($child, $children, $seen);
            }
        }

        return $person + [
            'children' => $nodes,
            'reports' => count($nodes) + array_sum(array_column($nodes, 'reports')),
        ];
    }
}
