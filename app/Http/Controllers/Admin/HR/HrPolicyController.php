<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Controller;
use App\Models\HrPolicy;
use App\Models\HrPolicyAssignment;
use App\Services\HR\HrComplianceService;
use App\Services\HR\PolicySigningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** HR/admins publish policies to all staff and approve the signed copies staff send back. */
class HrPolicyController extends Controller
{
    public function __construct(
        private readonly HrComplianceService $compliance,
        private readonly PolicySigningService $signing,
    ) {
    }

    public function index()
    {
        return view('admin.hr.policies.index', [
            'policies' => HrPolicy::withCount([
                'assignments',
                'assignments as submitted_count' => fn ($q) => $q->where('status', 'submitted'),
                'assignments as approved_count' => fn ($q) => $q->where('status', 'approved'),
            ])->orderByDesc('is_active')->orderBy('category')->orderBy('title')->get(),
        ]);
    }

    public function show(Request $request, HrPolicy $policy)
    {
        $policy->load(['assignments' => fn ($q) => $q->with(['user:id,name,email', 'reviewer:id,name'])]);
        $status = array_key_exists((string) $request->query('status'), HrPolicyAssignment::STATUSES) ? $request->query('status') : null;
        // What HR must act on comes first.
        $order = array_flip(['submitted', 'returned', 'pending', 'approved']);

        return view('admin.hr.policies.show', [
            'policy' => $policy,
            'status' => $status,
            'counts' => $policy->assignments->countBy('status'),
            'rows' => $policy->assignments->when($status, fn ($rows) => $rows->where('status', $status))
                ->sortBy(fn ($a) => [$order[$a->status] ?? 9, Str::lower((string) $a->user?->name)])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $policy = HrPolicy::create($this->validated($request) + ['created_by' => $request->user()->id]);
        $shared = $this->compliance->sharePolicyWithEveryone($policy, $request->user());

        return redirect()->route('admin.hr.policies.show', $policy)
            ->with('success', "Policy published. All {$shared} active staff can open it and have been told.");
    }

    public function update(Request $request, HrPolicy $policy)
    {
        $policy->update($this->validated($request, $policy));
        $newVersion = $policy->is_active && $request->boolean('new_version');
        if ($newVersion) {
            $this->signing->startNewVersion($policy);
        }
        if ($policy->is_active) {
            $this->compliance->sharePolicyWithEveryone($policy, $request->user());
        }

        return back()->with('success', 'Policy updated'.($newVersion ? ' and all staff told about the new version.' : '.'));
    }

    public function destroy(HrPolicy $policy)
    {
        $policy->update(['is_active' => false]);

        return back()->with('success', 'Policy archived. Staff no longer see it or need to sign it.');
    }

    public function remind(HrPolicy $policy)
    {
        $userIds = $policy->assignments()->whereNull('acknowledged_at')->pluck('user_id');
        $count = $this->compliance->sendReminders($userIds, 'policies');

        return back()->with('success', "Reminder sent to {$count} staff member(s).");
    }

    /** Approve one or many signed copies, or send one back with a reason. */
    public function review(Request $request, HrPolicy $policy)
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'return'])],
            'assignment_ids' => ['required', 'array', 'min:1'],
            'assignment_ids.*' => ['integer'],
            'reason' => ['required_if:decision,return', 'nullable', 'string', 'max:1000'],
        ], [
            'assignment_ids.required' => 'Select at least one signed copy.',
            'reason.required_if' => 'Tell the staff member what to correct.',
        ]);

        $done = $policy->assignments()->with(['user', 'policy'])->whereKey($data['assignment_ids'])->where('status', 'submitted')->get()
            ->filter(fn (HrPolicyAssignment $a) => $data['decision'] === 'approve'
                ? $this->signing->approve($a, $request->user())
                : $this->signing->sendBack($a, $request->user(), $data['reason']))
            ->count();

        if ($done === 0) {
            return back()->with('error', 'Those signed copies are no longer waiting for approval.');
        }

        return back()->with('success', $data['decision'] === 'approve'
            ? ($done === 1 ? 'Signed copy approved.' : "{$done} signed copies approved.")
            : 'Sent back. The staff member has been asked to sign again.');
    }

    public function signedCopy(HrPolicy $policy, HrPolicyAssignment $assignment)
    {
        abort_unless((int) $assignment->policy_id === (int) $policy->id, 404);

        return self::signedCopyResponse($assignment);
    }

    public function file(HrPolicy $policy)
    {
        abort_unless($policy->file_path && Storage::disk(HrPolicy::DISK)->exists($policy->file_path), 404);

        return Storage::disk(HrPolicy::DISK)->download($policy->file_path, $policy->file_name ?: Str::slug($policy->title));
    }

    public static function signedCopyResponse(HrPolicyAssignment $assignment)
    {
        abort_unless($assignment->signed_path && Storage::disk(HrPolicy::DISK)->exists($assignment->signed_path), 404);

        return Storage::disk(HrPolicy::DISK)->download($assignment->signed_path, Str::ascii((string) $assignment->user?->name).' - '.$assignment->signed_name);
    }

    private function validated(Request $request, ?HrPolicy $policy = null): array
    {
        $hasContent = $request->filled('body') || $policy?->file_path;
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'category' => ['nullable', 'string', 'max:80'],
            'version' => ['nullable', 'string', 'max:30'],
            'summary' => ['nullable', 'string', 'max:2000'],
            'body' => ['nullable', 'string', 'max:100000'],
            'file' => [$hasContent ? 'nullable' : 'required', 'file', 'mimes:pdf,doc,docx', 'max:20480'],
            'effective_date' => ['nullable', 'date'],
            'due_days' => ['nullable', 'integer', 'min:1', 'max:120'],
        ], ['file.required' => 'Upload the policy document or type the policy text.']);

        if ($file = $request->file('file')) {
            if ($policy?->file_path) {
                Storage::disk(HrPolicy::DISK)->delete($policy->file_path);
            }
            $data['file_path'] = $file->storeAs('hr/policies', Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), HrPolicy::DISK);
            $data['file_name'] = $file->getClientOriginalName();
        }
        unset($data['file']);

        $data['requires_acknowledgement'] = $request->boolean('requires_acknowledgement');
        $data['due_days'] = $data['due_days'] ?? 7;
        $data['is_active'] = $policy ? $request->boolean('is_active', true) : true;

        return $data;
    }
}
