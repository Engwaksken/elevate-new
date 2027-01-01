<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\OperationsRecord;
use App\Models\OperationsRecordEvent;
use App\Models\StaffMeeting;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\OperationsAccess;
use App\Support\PlanningAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Administration requests, compliance obligations, management actions and IT checks: one register, one workflow. */
class OperationsRecordController extends Controller
{
    use ExportsTables;

    private const DISK = 'local';

    private const FILE_RULES = ['mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:10240'];

    public function __construct(private NotificationDispatcher $notifications) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_if(OperationsAccess::boardOnly($user), 403);
        $status = (string) $request->query('status', 'open');
        $query = OperationsRecord::visibleTo($user)->with(['owner:id,name', 'requester:id,name', 'branch:id,name', 'department:id,name'])
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when(isset(OperationsRecord::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when(isset(OperationsRecord::KINDS[(string) $request->query('kind')]), fn ($q) => $q->where('kind', $request->query('kind')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', (string) $request->query('category')))
            ->when($request->filled('branch'), fn ($q) => $q->where('branch_id', $request->integer('branch')))
            ->when($request->filled('department'), fn ($q) => $q->where('department_id', $request->integer('department')))
            ->when($request->filled('owner'), fn ($q) => $q->where('owner_user_id', $request->integer('owner')))
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('reference', 'like', "%{$s}%")
                ->orWhere('source', 'like', "%{$s}%")->orWhereHas('owner', fn ($o) => $o->where('name', 'like', "%{$s}%"))))
            ->orderBy('due_date')->orderBy('id');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Operations Records', $query, [
                'Reference' => 'reference', 'Type' => fn ($r) => $r->kindLabel(), 'Category' => 'category', 'Title' => 'title', 'Priority' => fn ($r) => OperationsRecord::PRIORITIES[$r->priority] ?? $r->priority,
                'Branch' => fn ($r) => $r->branch?->name, 'Department' => fn ($r) => $r->department?->name, 'Requested by' => fn ($r) => $r->requester?->name, 'Owner' => fn ($r) => $r->owner?->name,
                'Due' => fn ($r) => $r->due_date->format('d M Y'), 'Status' => fn ($r) => $r->statusLabel(),
                'Estimated cost' => fn ($r) => $r->estimated_cost === null ? '' : $r->currency.' '.number_format((float) $r->estimated_cost, 2),
                'Actual cost' => fn ($r) => $r->actual_cost === null ? '' : $r->currency.' '.number_format((float) $r->actual_cost, 2),
            ]);
        }

        return view('admin.operations.records.index', [
            'records' => $query->paginate(25)->withQueryString(),
            'status' => $status,
            'owners' => User::whereIn('id', OperationsRecord::visibleTo($user)->select('owner_user_id'))->orderBy('name')->get(['id', 'name']),
        ] + self::formData($user));
    }

    public function show(Request $request, OperationsRecord $record)
    {
        $this->authorizeView($request->user(), $record);

        return view('admin.operations.records.show', [
            'record' => $record->load(['owner:id,name', 'requester:id,name', 'branch', 'department', 'meeting', 'events.user:id,name', 'deliverable.workplan.department:id,name']),
            'deliverables' => $record->canLink($request->user()) ? self::deliverables($request->user(), $record->activity_id) : collect(),
            'staff' => OperationsAccess::staff()->get(['id', 'name']),
            'me' => $request->user(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_if(OperationsAccess::boardOnly($user), 403);
        $kind = (string) $request->input('kind');
        $meeting = $request->filled('staff_meeting_id') ? StaffMeeting::findOrFail($request->integer('staff_meeting_id')) : null;
        abort_unless(self::canCreate($user, $kind, $meeting), 403);

        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(OperationsRecord::KINDS))]] + $this->rules($kind));
        $file = \App\Support\ManyFiles::from($request, 'evidence');
        unset($data['evidence']);
        $data['staff_meeting_id'] = $meeting?->id;
        $data['requester_user_id'] = $user->id;
        $data['department_id'] ??= Employee::where('user_id', $user->id)->value('department_id');
        // Travel and anything that costs money needs somebody else's approval first.
        $data['needs_approval'] = $kind === 'admin' && ($data['category'] === 'Travel' || (float) ($data['estimated_cost'] ?? 0) > 0);

        $draft = new OperationsRecord($data);
        $mayAssign = $meeting !== null || $draft->handledBy($user);
        if (! $mayAssign) {
            unset($data['owner_user_id']);
        }
        if ($kind === 'it') {
            $data['owner_user_id'] ??= $user->id;
        }
        $passed = $kind === 'it' && ($data['check_result'] ?? null) === 'passed';
        $data['status'] = match (true) {
            $passed => 'closed',
            ! $data['needs_approval'] && ! empty($data['owner_user_id']) => 'in_progress',
            default => 'submitted',
        };
        if ($passed) {
            $data += ['completed_by' => $user->id, 'completed_at' => now(), 'closed_at' => now()];
        }

        $record = DB::transaction(function () use ($data, $user, $file) {
            $record = OperationsRecord::create($data + ['reference' => OperationsRecord::nextReference($data['kind'])]);
            $record->log($user, 'Created', null, $this->keep($file))->keepMoreFiles(array_slice($file, 1), 'operations-evidence');

            return $record;
        });

        if ($record->status === 'in_progress') {
            $this->tell([$record->owner_user_id], $record, $user, 'Assigned to you', "{$user->name} assigned this to you. Due ".$record->due_date->format('d M Y').'.');
        } elseif ($record->status === 'submitted') {
            $this->tell($this->deciders($record), $record, $user, $record->needs_approval ? 'Approval needed' : 'New request', "{$user->name} submitted this. Due ".$record->due_date->format('d M Y').'.');
        }
        if ($record->priority === 'urgent' && $record->status !== 'closed') {
            $this->tell(OperationsAccess::withRoles(config('operations.coo_roles'))->modelKeys(), $record, $user, 'Urgent', 'An urgent operations record was logged.');
        }

        return redirect()->to($meeting ? route('admin.meetings.show', $meeting).'#actions' : route('admin.operations.records.show', $record))->with('success', "{$record->reference} saved.");
    }

    /** The requester corrects a returned request and sends it again. */
    public function update(Request $request, OperationsRecord $record)
    {
        $user = $request->user();
        abort_unless((int) $record->requester_user_id === (int) $user->id && in_array($record->status, ['submitted', 'returned'], true), 403);
        $data = $request->validate(array_intersect_key($this->rules($record->kind), array_flip(['title', 'description', 'priority', 'due_date', 'estimated_cost', 'destination', 'travel_from', 'travel_to', 'category'])));
        $data['needs_approval'] = $record->kind === 'admin' && ($data['category'] === 'Travel' || (float) ($data['estimated_cost'] ?? 0) > 0);
        $record->update($data + ['status' => 'submitted']);
        $record->log($user, 'Sent again');
        $this->tell($this->deciders($record), $record, $user, 'Request updated', "{$user->name} changed this request and sent it again.");

        return back()->with('success', 'Request sent again.');
    }

    /** Every step of the workflow. Each one checks the status and the person, and is written to the history. */
    public function act(Request $request, OperationsRecord $record)
    {
        $user = $request->user();
        $this->authorizeView($user, $record);
        $action = (string) $request->input('action');
        $allowed = match ($action) {
            'approve', 'return', 'reject' => $record->canDecide($user),
            'assign' => $record->status === 'in_progress' && $record->handledBy($user),
            'reschedule' => $record->isOpen() && ($record->handledBy($user) || (int) $record->owner_user_id === (int) $user->id),
            'complete' => $record->canWork($user),
            'verify', 'reopen' => $record->canVerify($user),
            'cancel' => $record->isOpen() && ($record->handledBy($user) || ((int) $record->requester_user_id === (int) $user->id && $record->status !== 'in_progress')),
            'note' => $record->canNote($user),
            'link' => $record->canLink($user),
            default => false,
        };
        abort_unless($allowed, 403, 'You cannot do that on this record now.');

        $staff = OperationsAccess::staff()->pluck('id')->all();
        $data = $request->validate([
            'note' => [in_array($action, ['return', 'reject', 'reschedule', 'complete', 'reopen', 'cancel', 'note'], true) ? 'required' : 'nullable', 'string', 'max:5000'],
            'owner_user_id' => [in_array($action, ['approve', 'assign'], true) ? 'required' : 'nullable', 'integer', Rule::in($staff)],
            'due_date' => [$action === 'reschedule' ? 'required' : 'nullable', 'date', 'after_or_equal:today'],
            'actual_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'decision' => ['nullable', 'string', 'max:5000'],
            'activity_id' => ['nullable', 'integer', Rule::in($action === 'link' ? self::deliverables($user, $record->activity_id)->modelKeys() : [])],
            'evidence' => ['nullable', \App\Support\ManyFiles::rule(self::FILE_RULES)],
        ], ['note.required' => 'Write a short note or reason.'], ['owner_user_id' => 'owner', 'due_date' => 'new due date']);
        $file = \App\Support\ManyFiles::from($request, 'evidence');

        if ($action === 'complete' && $record->kind === 'obligation' && ! $file && ! $record->events()->whereNotNull('file_path')->exists()) {
            throw ValidationException::withMessages(['evidence' => 'Attach the evidence (the permit, receipt or report) before completing an obligation.']);
        }

        [$changes, $label] = match ($action) {
            'approve' => [['status' => 'in_progress', 'owner_user_id' => $data['owner_user_id'] ?? null, 'approved_by' => $user->id, 'approved_at' => now()], $record->needs_approval ? 'Approved' : 'Accepted'],
            'return' => [['status' => 'returned'], 'Returned'],
            'reject' => [['status' => 'rejected'], 'Rejected'],
            'assign' => [['owner_user_id' => $data['owner_user_id'] ?? null], 'Reassigned'],
            'reschedule' => [['due_date' => $data['due_date'] ?? null, 'reminded_at' => null, 'escalation_level' => 0], 'Rescheduled from '.$record->due_date->format('d M Y')],
            'complete' => [['status' => 'completed', 'completed_by' => $user->id, 'completed_at' => now()] + (isset($data['actual_cost']) ? ['actual_cost' => $data['actual_cost']] : []), 'Completed'],
            'verify' => [['status' => 'closed', 'closed_by' => $user->id, 'closed_at' => now()], 'Checked and closed'],
            'reopen' => [['status' => 'in_progress', 'completed_by' => null, 'completed_at' => null], 'Sent back'],
            'cancel' => [['status' => 'cancelled', 'closed_by' => $user->id, 'closed_at' => now()], 'Cancelled'],
            'note' => [[], 'Note'],
            'link' => [['decision' => $data['decision'] ?? null, 'activity_id' => $data['activity_id'] ?? null], 'Decision and work plan link updated'],
        };

        $next = DB::transaction(function () use ($record, $changes, $label, $data, $file, $user, $action) {
            // Somebody else may have acted since this page was opened.
            $current = OperationsRecord::whereKey($record->id)->lockForUpdate()->value('status');
            abort_if($current !== $record->status, 409, 'This record has just changed. Open it again.');
            $record->update($changes);
            $record->log($user, $label, $data['note'] ?? null, $this->keep($file))->keepMoreFiles(array_slice($file, 1), 'operations-evidence');

            return $action === 'verify' ? $this->renew($record, $user) : null;
        });

        $note = filled($data['note'] ?? null) ? ' '.Str::limit($data['note'], 300) : '';
        match ($action) {
            'approve', 'assign' => $this->tell([$record->owner_user_id], $record, $user, 'Assigned to you', 'Due '.$record->due_date->format('d M Y').'.'.$note),
            'complete' => $this->tell([$record->requester_user_id, ...$this->deciders($record)], $record, $user, 'Ready to check', "{$user->name} completed this. Check it and close it.".$note),
            'note', 'link' => null,
            default => $this->tell([$record->requester_user_id, $record->owner_user_id], $record, $user, $label, "By {$user->name}.".$note),
        };
        if ($action === 'approve') {
            $this->tell([$record->requester_user_id], $record, $user, $label, "By {$user->name}.".$note);
        }

        return back()->with('success', "{$record->reference}: ".lcfirst($label).'.'.($next ? " The next one is {$next->reference}, due ".$next->due_date->format('d M Y').'.' : ''));
    }

    public function file(Request $request, OperationsRecordEvent $event)
    {
        $this->authorizeView($request->user(), $event->record);
        if ($more = $event->furtherFile($request->query('more'))) {
            return $more->send();
        }
        abort_unless($event->file_path && Storage::disk(self::DISK)->exists($event->file_path), 404);

        return Storage::disk(self::DISK)->download($event->file_path, Str::ascii($event->file_name ?: 'evidence'), ['X-Content-Type-Options' => 'nosniff']);
    }

    /** Options of the "new record" form and the filters. */
    public static function formData(User $user): array
    {
        $kinds = array_filter(array_keys(OperationsRecord::KINDS), fn ($k) => self::canCreate($user, $k));

        return [
            'kinds' => array_values($kinds),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'departments' => Department::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'staff' => OperationsAccess::staff()->get(['id', 'name']),
            'deliverables' => in_array('action', $kinds, true) || StaffMeeting::where('secretary_user_id', $user->id)->orWhere('chair_user_id', $user->id)->exists() ? self::deliverables($user) : collect(),
            'mayAssign' => OperationsAccess::manages($user) || OperationsAccess::handlesIt($user) || OperationsAccess::headedDepartments($user) !== [],
        ];
    }

    /** Deliverables of approved work plans, and the one already chosen. */
    public static function deliverables(User $user, ?int $chosen = null)
    {
        if (! PlanningAccess::opensWorkplans($user)) {
            return $chosen ? Activity::with('workplan.department:id,name')->whereKey($chosen)->get() : (new Activity)->newCollection();
        }

        return Activity::linkable()->when($chosen, fn ($q) => $q->orWhere('id', $chosen))->with('workplan.department:id,name')->orderBy('activity_code')->orderBy('title')->get();
    }

    public static function canCreate(User $user, string $kind, ?StaffMeeting $meeting = null): bool
    {
        if ($meeting) {
            return $kind === 'action' && $meeting->canRecord($user) && ! $meeting->cancelled_at;
        }

        return match ($kind) {
            'admin' => true,
            'obligation' => OperationsAccess::manages($user),
            'action' => OperationsAccess::manages($user) || OperationsAccess::headedDepartments($user) !== [],
            'it' => OperationsAccess::handlesIt($user),
            default => false,
        };
    }

    private function rules(string $kind): array
    {
        $it = $kind === 'it';

        return [
            'category' => ['required', Rule::in(OperationsRecord::KINDS[$kind][2] ?? [])],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'priority' => ['required', Rule::in(array_keys(OperationsRecord::PRIORITIES))],
            'source' => ['nullable', 'string', 'max:255'],
            'decision' => [$kind === 'action' ? 'nullable' : 'prohibited', 'nullable', 'string', 'max:5000'],
            'activity_id' => [$kind === 'action' ? 'nullable' : 'prohibited', 'nullable', 'integer', Rule::in($kind === 'action' ? self::deliverables(request()->user())->modelKeys() : [])],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'owner_user_id' => [in_array($kind, ['obligation', 'action'], true) ? 'required' : 'nullable', 'integer', Rule::in(OperationsAccess::staff()->pluck('id')->all())],
            // An IT check is logged on the day it was done; everything else is still to come.
            'due_date' => ['required', 'date', $it ? 'before_or_equal:today' : 'after_or_equal:today'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'destination' => ['nullable', 'required_if:category,Travel', 'string', 'max:255'],
            'travel_from' => ['nullable', 'required_if:category,Travel', 'date'],
            'travel_to' => ['nullable', 'required_if:category,Travel', 'date', 'after_or_equal:travel_from'],
            'recurrence' => ['nullable', Rule::in(array_keys(OperationsRecord::RECURRENCE))],
            'check_result' => [$it ? 'required_unless:category,Outage' : 'nullable', 'nullable', Rule::in(['passed', 'failed'])],
            'downtime_minutes' => [$it ? 'required_if:category,Outage' : 'nullable', 'nullable', 'integer', 'min:0', 'max:525600'],
            'evidence' => ['nullable', \App\Support\ManyFiles::rule(self::FILE_RULES)],
        ];
    }

    /** A repeating obligation comes back with its next due date. */
    private function renew(OperationsRecord $record, User $by): ?OperationsRecord
    {
        $months = OperationsRecord::RECURRENCE[$record->recurrence] ?? null;
        if ($record->kind !== 'obligation' || ! $months) {
            return null;
        }
        $due = $record->due_date->copy()->addMonthsNoOverflow($months);
        while ($due->lt(today())) {
            $due->addMonthsNoOverflow($months);
        }
        $next = OperationsRecord::create($record->only(['kind', 'category', 'title', 'description', 'priority', 'source', 'branch_id', 'department_id', 'requester_user_id', 'owner_user_id', 'recurrence'])
            + ['reference' => OperationsRecord::nextReference($record->kind), 'due_date' => $due, 'status' => 'in_progress']);
        $next->log($by, 'Created', "Renewal of {$record->reference}");

        return $next;
    }

    private function keep(array $files): array
    {
        $file = $files[0] ?? null;

        return $file ? ['file_path' => $file->store('operations-evidence', self::DISK), 'file_name' => Str::limit($file->getClientOriginalName(), 200, '')] : [];
    }

    /** The department's lead, else the module lead. */
    private function deciders(OperationsRecord $record): array
    {
        $head = $record->department?->head_user_id;

        return $head && (int) $head !== (int) $record->requester_user_id ? [$head]
            : OperationsAccess::withRoles(config('operations.module_leads.'.$record->kind) ?? config('operations.module_leads.default'))->modelKeys();
    }

    private function tell(array $ids, OperationsRecord $record, User $by, string $what, string $message): void
    {
        $ids = array_diff(array_unique(array_map('intval', array_filter($ids))), [(int) $by->id]);
        if ($ids) {
            $this->notifications->notifyMany(User::whereIn('id', $ids)->where('status', 'active')->get(), 'operations_record', Str::limit("{$what}: {$record->reference} {$record->title}", 180), $message, route('admin.operations.records.show', $record, false));
        }
    }

    private function authorizeView(User $user, OperationsRecord $record): void
    {
        abort_unless(OperationsRecord::visibleTo($user)->whereKey($record->id)->exists(), 403);
    }
}
