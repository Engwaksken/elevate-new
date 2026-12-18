<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CleaningCheck;
use App\Models\CleaningTask;
use App\Models\RoomBooking;
use App\Models\StaffMeeting;
use App\Models\StockItem;
use App\Support\OfficeCareAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The office assistants' dashboard: today's cleaning checklist, the rooms to set up for meetings,
 * cleaning and kitchen supplies running low, and the weekly cleaning schedule.
 */
class OfficeCareController extends Controller
{
    public const SUPPLY_CATEGORIES = ['Cleaning supplies', 'Kitchen and refreshments', 'Safety and first aid'];

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(OfficeCareAccess::ready() && OfficeCareAccess::views($user), 403);
        $manages = OfficeCareAccess::manages($user);
        $today = today();

        $tasks = CleaningTask::active()->with('assignee:id,name')->orderBy('area')->orderBy('task')->get();
        $checks = CleaningCheck::with('doer:id,name')->whereDate('check_date', $today)->get()->keyBy('cleaning_task_id');
        $mine = $tasks->filter(fn ($t) => $t->isDueOn($today) && ($manages || in_array($t->assigned_user_id, [null, $user->id], false)));

        $weekFrom = $today->copy()->subDays(6);
        $weekChecks = CleaningCheck::whereIn('cleaning_task_id', $tasks->pluck('id'))->whereDate('check_date', '>=', $weekFrom)->whereDate('check_date', '<=', $today)->where('status', 'done')
            ->selectRaw('cleaning_task_id, count(*) as total')->groupBy('cleaning_task_id')->pluck('total', 'cleaning_task_id');
        $expected = $tasks->sum(fn ($t) => $t->timesDue($weekFrom, $today));

        return view('admin.office-care.index', [
            'today' => $mine->values(),
            'checks' => $checks,
            'progress' => ['done' => $mine->filter(fn ($t) => ($checks[$t->id]->status ?? null) === 'done')->count(), 'total' => $mine->count()],
            'week' => ['done' => (int) $weekChecks->sum(), 'expected' => $expected],
            'rooms' => RoomBooking::ready() ? RoomBooking::active()->with(['room.building:id,title', 'booker:id,name'])->whereDate('starts_at', $today)->orderBy('starts_at')->get() : collect(),
            'tomorrow' => RoomBooking::ready() ? RoomBooking::active()->whereDate('starts_at', $today->copy()->addDay())->count() : 0,
            'visitors' => Schema::hasTable('administration_entries') ? \App\Models\AdministrationEntry::where('register', 'visitors')->whereIn('status', ['Expected', 'Signed in'])->whereDate('entry_date', $today)->count() : 0,
            'supplies' => Schema::hasTable('stock_items') ? StockItem::low()->whereIn('category', self::SUPPLY_CATEGORIES)->withBalance()->orderBy('name')->get() : collect(),
            'meetingRooms' => Schema::hasTable('staff_meetings') ? StaffMeeting::whereNull('cancelled_at')->whereDate('starts_at', $today)->count() : 0,
            'schedule' => $manages ? $tasks : collect(),
            'weekByTask' => $weekChecks,
            'weekFrom' => $weekFrom,
            'manages' => $manages,
            'assistants' => $manages ? OfficeCareAccess::assistants() : collect(),
            'inactive' => $manages ? CleaningTask::where('is_active', false)->orderBy('area')->get() : collect(),
        ]);
    }

    /** Done or skipped today; "undo" takes today's mark away. */
    public function check(Request $request, CleaningTask $task)
    {
        $user = $request->user();
        abort_unless(OfficeCareAccess::ready() && OfficeCareAccess::canCheck($user, $task), 403);
        abort_unless($task->is_active && $task->isDueOn(today()), 422, 'This task is not on today\'s list.');
        $data = $request->validate([
            'status' => ['required', Rule::in(['done', 'skipped', 'undo'])],
            'note' => ['nullable', 'required_if:status,skipped', 'string', 'max:500'],
        ], ['note.required_if' => 'Say why it was skipped.']);

        $existing = $task->checks()->whereDate('check_date', today())->first();
        if ($data['status'] === 'undo') {
            if ($existing && ((int) $existing->done_by === (int) $user->id || OfficeCareAccess::manages($user))) {
                $existing->delete();
            }

            return back()->with('success', 'Mark taken away.');
        }
        if ($existing) {
            $existing->update(['status' => $data['status'], 'note' => $data['note'] ?? null, 'done_by' => $user->id]);
        } else {
            $task->checks()->create(['check_date' => today()->toDateString(), 'status' => $data['status'], 'note' => $data['note'] ?? null, 'done_by' => $user->id]);
        }

        return back()->with('success', $data['status'] === 'done' ? "Done: {$task->task}." : "Skipped: {$task->task}.");
    }

    public function store(Request $request)
    {
        abort_unless(OfficeCareAccess::ready() && OfficeCareAccess::manages($request->user()), 403);
        CleaningTask::create($this->validated($request) + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Cleaning task added to the schedule.');
    }

    public function update(Request $request, CleaningTask $task)
    {
        abort_unless(OfficeCareAccess::ready() && OfficeCareAccess::manages($request->user()), 403);
        $task->update($this->validated($request, $task));

        return back()->with('success', 'Cleaning task saved.');
    }

    /** Takes a task off the schedule, or puts it back. Its history is kept either way. */
    public function toggle(Request $request, CleaningTask $task)
    {
        abort_unless(OfficeCareAccess::ready() && OfficeCareAccess::manages($request->user()), 403);
        $task->update(['is_active' => ! $task->is_active]);

        return back()->with('success', $task->is_active ? 'Task back on the schedule.' : 'Task taken off the schedule. Its history is kept.');
    }

    private function validated(Request $request, ?CleaningTask $task = null): array
    {
        $assistants = OfficeCareAccess::assistants()->pluck('id')->push($task?->assigned_user_id)->filter()->all();
        $data = $request->validate([
            'area' => ['required', 'string', 'max:255'],
            'task' => ['required', 'string', 'max:255'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'days' => ['required', 'array', 'min:1', 'max:7'],
            'days.*' => ['integer', Rule::in(array_keys(StaffMeeting::DAYS))],
            'assigned_user_id' => ['nullable', 'integer', Rule::in($assistants)],
        ], ['days.required' => 'Choose the days it is done on.'], ['assigned_user_id' => 'office assistant', 'area' => 'area or room']);
        $days = array_values(array_unique(array_map('intval', $data['days'])));
        sort($days);
        if (! $days) {
            throw ValidationException::withMessages(['days' => 'Choose the days it is done on.']);
        }
        $data['days'] = implode(',', $days);

        return $data;
    }
}
