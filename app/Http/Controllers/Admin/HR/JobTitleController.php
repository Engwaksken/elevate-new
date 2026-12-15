<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Job titles staff are given on their employee record (stored as positions).
 * Titles in use cannot be deleted: deactivate them, or merge a duplicate into
 * the title to keep, which moves its employees across.
 */
class JobTitleController extends Controller
{
    use ExportsTables;

    public function index(Request $request)
    {
        $query = Position::query()->with('department:id,name')->withCount('employees');

        if ($search = trim((string) $request->get('search'))) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('grade', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%"));
        }
        if (in_array($status = $request->get('status'), ['active', 'inactive'], true)) {
            $query->where('is_active', $status === 'active');
        }
        if ($department = $request->integer('department')) {
            $query->where('department_id', $department);
        }
        if ($request->get('usage') === 'unused') {
            $query->doesntHave('employees');
        }
        $query->orderBy('title');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Job titles', $query, [
                'Job title' => 'title',
                'Department' => 'department.name',
                'Grade' => 'grade',
                'Staff' => 'employees_count',
                'Status' => fn ($p) => $p->is_active ? 'Active' : 'Inactive',
                'Description' => 'description',
            ]);
        }

        $perPage = in_array((int) $request->get('per_page'), [10, 20, 25, 50, 100], true) ? (int) $request->get('per_page') : 25;

        return view('admin.hr.job-titles.index', [
            'titles' => $query->paginate($perPage)->withQueryString(),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'allTitles' => Position::orderBy('title')->get(['id', 'title', 'is_active']),
            'stats' => [
                'total' => Position::count(),
                'active' => Position::where('is_active', true)->count(),
                'unused' => Position::doesntHave('employees')->count(),
                'staff' => Employee::whereNotNull('position_id')->count(),
            ],
            'blankStaff' => Employee::whereNull('position_id')->whereHas('user', fn ($q) => $q->where('user_type', 'staff'))->count(),
        ]);
    }

    /** Give staff with no job title the one their role suggests (App\Support\RoleJobTitles). */
    public function fillFromRoles(\App\Services\HR\EmployeeProvisioner $provisioner, AuditService $audit)
    {
        $filled = $provisioner->fillBlankJobTitles();
        if ($filled) {
            $audit->log('employees', 'job_titles_filled_from_roles', null, [], ['employees' => $filled]);
        }

        return back()->with('success', $filled
            ? "{$filled} staff member(s) given the job title of their role."
            : 'No blank job titles could be filled. Staff without one have no role that matches a post.');
    }

    public function store(Request $request, AuditService $audit)
    {
        $position = Position::create($this->validated($request));
        $audit->log('positions', 'created', $position, [], $position->toArray());

        return back()->with('success', "Job title \"{$position->title}\" added.");
    }

    public function update(Request $request, Position $position, AuditService $audit)
    {
        $old = $position->toArray();
        $position->update($this->validated($request, $position));
        $audit->log('positions', 'updated', $position, $old, $position->fresh()->toArray());

        return back()->with('success', "Job title \"{$position->title}\" updated.");
    }

    public function toggle(Position $position, AuditService $audit)
    {
        $old = $position->toArray();
        $position->update(['is_active' => ! $position->is_active]);
        $audit->log('positions', 'updated', $position, $old, $position->fresh()->toArray());

        return back()->with('success', "\"{$position->title}\" ".($position->is_active
            ? 'is active again.'
            : 'deactivated. It is no longer offered on forms; staff who have it keep it.'));
    }

    public function destroy(Position $position, AuditService $audit)
    {
        if ($count = $position->employees()->count()) {
            return back()->with('error', "\"{$position->title}\" is held by {$count} staff member(s). Deactivate it, or merge it into another title.");
        }
        $old = $position->toArray();
        $position->delete();
        $audit->log('positions', 'deleted', null, $old, []);

        return back()->with('success', "Job title \"{$old['title']}\" deleted.");
    }

    /** Move everyone from a duplicate title to the one to keep, then delete the duplicate. */
    public function merge(Request $request, Position $position, AuditService $audit)
    {
        $data = $request->validate(['target_id' => ['required', Rule::exists('positions', 'id'), Rule::notIn([$position->id])]], [
            'target_id.not_in' => 'Choose a different job title to merge into.',
        ], ['target_id' => 'job title to keep']);
        $target = Position::findOrFail($data['target_id']);

        $moved = DB::transaction(function () use ($position, $target) {
            $moved = Employee::where('position_id', $position->id)->update(['position_id' => $target->id]);
            $position->delete();

            return $moved;
        });
        $audit->log('positions', 'merged', $target, $position->toArray(), ['merged_into' => $target->id, 'employees_moved' => $moved]);

        return back()->with('success', "\"{$position->title}\" merged into \"{$target->title}\"; {$moved} staff member(s) moved.");
    }

    private function validated(Request $request, ?Position $position = null): array
    {
        $request->merge(['title' => trim(preg_replace('/\s+/', ' ', (string) $request->input('title')))]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'department_id' => ['nullable', Rule::exists('departments', 'id')],
            'grade' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [], ['department_id' => 'department']);

        $duplicate = Position::whereRaw('LOWER(title) = ?', [mb_strtolower($data['title'])])
            ->when($position, fn ($q) => $q->whereKeyNot($position->id))->first();
        if ($duplicate) {
            throw ValidationException::withMessages(['title' => "\"{$duplicate->title}\" already exists".($duplicate->is_active ? '.' : ' (inactive). Activate it instead.')]);
        }

        return $data + ['is_active' => $position ? $request->boolean('is_active', $position->is_active) : true];
    }
}
