<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Risk;
use App\Models\User;
use App\Services\NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RiskController extends Controller
{
    use ExportsTables;

    public function __construct(private NotificationDispatcher $notifications) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $manages = Risk::canManage($user);
        $visible = fn () => Risk::query()->when(! $manages, fn ($q) => $q->where('owner_user_id', $user->id));
        abort_unless($manages || $visible()->exists(), 403);

        $status = (string) $request->query('status', 'active');
        $level = (string) $request->query('level');
        $query = $visible()->with('owner:id,name')
            ->when($status === 'active', fn ($q) => $q->active())
            ->when($status === 'due', fn ($q) => $q->reviewDue())
            ->when(isset(Risk::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when(isset(Risk::LEVELS[$level]), fn ($q) => $q->ofLevel($level))
            ->when(in_array($request->query('category'), Risk::CATEGORIES, true), fn ($q) => $q->where('category', $request->query('category')))
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")
                ->orWhere('reference', 'like', "%{$s}%")->orWhere('description', 'like', "%{$s}%")->orWhereHas('owner', fn ($o) => $o->where('name', 'like', "%{$s}%"))))
            ->mostSerious();

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Risk Register', $query, [
                'Reference' => 'reference', 'Risk' => 'title', 'Description' => 'description', 'Category' => 'category',
                'Likelihood' => fn ($r) => $r->likelihood, 'Impact' => fn ($r) => $r->impact, 'Score' => fn ($r) => $r->score(),
                'Level' => fn ($r) => ucfirst($r->level()), 'Owner' => fn ($r) => $r->owner?->name, 'Plan' => 'plan', 'Progress' => 'progress',
                'Review date' => fn ($r) => $r->review_date->format('d M Y'), 'Status' => fn ($r) => Risk::STATUSES[$r->status] ?? $r->status,
            ]);
        }

        return view('admin.risks.index', [
            'risks' => $query->paginate(25)->withQueryString(),
            'canManage' => $manages,
            'canDelete' => $user->isSuperAdmin(),
            'owners' => $manages ? self::owners() : collect(),
            'filters' => ['status' => $status, 'level' => $level],
            'stats' => [
                'active' => $visible()->active()->count(),
                'high' => $visible()->active()->ofLevel('high')->count(),
                'due' => $visible()->reviewDue()->count(),
                'closed' => $visible()->where('status', 'closed')->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(Risk::canManage($request->user()), 403);
        $data = $request->validate($this->rules($request, null));
        $risk = Risk::create($data + ['reference' => Risk::nextReference(), 'created_by' => $request->user()->id]);
        $this->tellOwner($risk, $request->user());

        return back()->with('success', "{$risk->reference} added to the risk register.");
    }

    public function update(Request $request, Risk $risk)
    {
        $user = $request->user();
        $manages = Risk::canManage($user);
        abort_unless($manages || (int) $risk->owner_user_id === (int) $user->id, 403);

        // An owner reports on the risk; the rating, plan and owner are set by whoever keeps the register.
        $rules = $this->rules($request, $risk);
        $risk->fill($request->validate($manages ? $rules : array_intersect_key($rules, array_flip(['status', 'progress', 'review_date']))));
        if ($risk->isDirty('status')) {
            $risk->closed_at = $risk->status === 'closed' ? now() : null;
        }
        $newOwner = $risk->isDirty('owner_user_id');
        $risk->save();
        if ($newOwner) {
            $this->tellOwner($risk->load('owner'), $user);
        }

        return back()->with('success', "{$risk->reference} updated.");
    }

    public function destroy(Request $request, Risk $risk)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $risk->delete();

        return back()->with('success', "{$risk->reference} deleted.");
    }

    /** Active staff who can own a risk. */
    public static function owners()
    {
        return User::where('user_type', 'staff')->where('status', 'active')->orderBy('name')->get(['id', 'name']);
    }

    private function rules(Request $request, ?Risk $risk): array
    {
        $closing = $risk !== null && $request->input('status') === 'closed';
        $sameDate = $risk !== null && $request->input('review_date') === $risk->review_date->toDateString();

        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'category' => ['required', Rule::in(Risk::CATEGORIES)],
            'likelihood' => ['required', 'integer', 'between:1,5'],
            'impact' => ['required', 'integer', 'between:1,5'],
            // The current owner stays valid after leaving, so old risks can still be edited.
            'owner_user_id' => ['required', 'integer', Rule::in([...self::owners()->modelKeys(), ...array_filter([$risk?->owner_user_id])])],
            'plan' => ['required', 'string', 'max:5000'],
            'progress' => [$closing ? 'required' : 'nullable', 'string', 'max:5000'],
            'review_date' => ['required', 'date', ...($closing || $sameDate ? [] : ['after_or_equal:today'])],
            'status' => ['required', Rule::in($risk ? array_keys(Risk::STATUSES) : ['open', 'treating', 'accepted'])],
        ];
    }

    private function tellOwner(Risk $risk, User $by): void
    {
        if ($risk->owner && (int) $risk->owner_user_id !== (int) $by->id) {
            $this->notifications->notify($risk->owner, 'risk_assigned', 'You own a risk: '.$risk->title,
                "{$by->name} made you the owner of {$risk->reference} (".$risk->level().' level). Review it by '.$risk->review_date->format('d M Y').'.',
                route('admin.risks.index', ['search' => $risk->reference], false));
        }
    }
}
