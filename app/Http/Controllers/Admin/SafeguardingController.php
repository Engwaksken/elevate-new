<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SafeguardingCase;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\SafeguardingAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Safeguarding concerns: any member of staff reports one; the Safeguarding Officer (and the
 * Executive Director) assess, refer and close it. Notifications never carry what was reported.
 */
class SafeguardingController extends Controller
{
    public function __construct(private NotificationDispatcher $notifications) {}

    /** The reporting form, and how the person's own reports stand. */
    public function report(Request $request)
    {
        abort_unless(SafeguardingAccess::ready() && SafeguardingAccess::reports($request->user()), 403);

        return view('admin.safeguarding.report', [
            'mine' => SafeguardingCase::where('reported_by', $request->user()->id)->latest()->limit(20)->get(['id', 'reference', 'category', 'status', 'created_at']),
            'handlers' => SafeguardingAccess::handlers(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless(SafeguardingAccess::ready() && SafeguardingAccess::reports($request->user()), 403);
        $data = $request->validate([
            'category' => ['required', Rule::in(SafeguardingCase::CATEGORIES)],
            'about' => ['required', Rule::in(SafeguardingCase::ABOUT)],
            'affected_name' => ['nullable', 'string', 'max:255'],
            'occurred_on' => ['nullable', 'date', 'before_or_equal:today'],
            'location' => ['nullable', 'string', 'max:255'],
            'details' => ['required', 'string', 'min:10', 'max:20000'],
            'immediate_action' => ['nullable', 'string', 'max:5000'],
            'risk_level' => ['required', Rule::in(SafeguardingCase::RISKS)],
        ], [], ['about' => 'who it concerns', 'risk_level' => 'how urgent it is', 'occurred_on' => 'date']);

        $case = DB::transaction(function () use ($data, $request) {
            $case = SafeguardingCase::create($data + [
                'reference' => SafeguardingCase::nextReference(), 'reported_by' => $request->user()->id, 'status' => 'reported',
                'next_review_date' => today()->addDays(SafeguardingCase::FIRST_REVIEW_DAYS[$data['risk_level']]),
            ]);
            $case->notes()->create(['user_id' => $request->user()->id, 'status_to' => 'reported', 'note' => 'Concern reported.']);

            return $case;
        });
        $handlers = SafeguardingAccess::handlers()->reject(fn ($u) => (int) $u->id === (int) $request->user()->id);
        $this->notifications->notifyMany(User::whereIn('id', $handlers->pluck('id'))->get(), 'safeguarding',
            ($case->risk_level === 'Critical' ? 'URGENT: ' : '').'Safeguarding concern '.$case->reference,
            'A new safeguarding concern was reported ('.strtolower($case->risk_level).' urgency). Open it to read it.', route('admin.safeguarding.cases.show', $case, false));

        return redirect()->route('admin.safeguarding.report')->with('success', "Thank you. Your concern was received as {$case->reference}. Only the safeguarding team can read it.");
    }

    public function dashboard(Request $request)
    {
        $this->authorizeHandler($request);
        $open = fn () => SafeguardingCase::open();
        $year = now()->startOfYear();

        return view('admin.safeguarding.dashboard', [
            'stats' => [
                'open' => $open()->count(),
                'serious' => $open()->whereIn('risk_level', ['High', 'Critical'])->count(),
                'new' => SafeguardingCase::where('status', 'reported')->count(),
                'late' => SafeguardingCase::where('status', 'reported')->where('created_at', '<', now()->subDay())->count(),
                'due' => SafeguardingCase::reviewDue()->count(),
                'closed' => SafeguardingCase::where('status', 'closed')->where('closed_at', '>=', now()->subDays(90))->count(),
            ],
            'cases' => $open()->with('handler:id,name')->mostSerious()->limit(10)->get(),
            'byCategory' => SafeguardingCase::where('created_at', '>=', $year)->select('category', DB::raw('count(*) as total'))->groupBy('category')->orderByDesc('total')->pluck('total', 'category'),
            'byAbout' => SafeguardingCase::where('created_at', '>=', $year)->select('about', DB::raw('count(*) as total'))->groupBy('about')->orderByDesc('total')->pluck('total', 'about'),
            'policy' => $this->policy(),
            'risks' => $this->safe(fn () => Schema::hasTable('risk_register') ? \App\Models\Risk::active()->where('category', 'Safeguarding')->with('owner:id,name')->mostSerious()->limit(5)->get() : collect(), collect()),
            'stories' => $this->safe(fn () => Schema::hasTable('success_stories') ? DB::table('success_stories')->whereNull('deleted_at')->whereIn('status', ['submitted', 'approved'])->where(fn ($q) => $q->where('consent_obtained', false)->orWhereNull('consent_obtained'))->count() : 0, 0),
            'links' => array_filter(['policies' => Route::has('admin.hr.policies.index') ? route('admin.hr.policies.index') : null, 'risks' => Route::has('admin.risks.index') ? route('admin.risks.index', ['category' => 'Safeguarding']) : null, 'stories' => Route::has('admin.meal.stories.index') ? route('admin.meal.stories.index') : null]),
        ]);
    }

    public function index(Request $request)
    {
        $this->authorizeHandler($request);
        $status = (string) $request->query('status', 'open');
        $cases = SafeguardingCase::with(['handler:id,name'])
            ->when($status === 'open', fn ($q) => $q->open())
            ->when($status === 'due', fn ($q) => $q->reviewDue())
            ->when(isset(SafeguardingCase::STATUSES[$status]), fn ($q) => $q->where('status', $status))
            ->when(in_array($request->query('risk'), SafeguardingCase::RISKS, true), fn ($q) => $q->where('risk_level', $request->query('risk')))
            ->when(in_array($request->query('category'), SafeguardingCase::CATEGORIES, true), fn ($q) => $q->where('category', $request->query('category')))
            // Details are encrypted, so only the reference can be searched.
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where('reference', 'like', "%{$s}%"))
            ->mostSerious()->paginate(25)->withQueryString();

        return view('admin.safeguarding.index', ['cases' => $cases, 'status' => $status]);
    }

    public function show(Request $request, SafeguardingCase $case)
    {
        $this->authorizeHandler($request);

        return view('admin.safeguarding.show', [
            'case' => $case->load(['reporter:id,name,email', 'handler:id,name', 'notes.author:id,name']),
            'handlers' => SafeguardingAccess::handlers(),
        ]);
    }

    public function update(Request $request, SafeguardingCase $case)
    {
        $this->authorizeHandler($request);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(SafeguardingCase::STATUSES))],
            'risk_level' => ['required', Rule::in(SafeguardingCase::RISKS)],
            'handler_user_id' => ['nullable', 'integer', Rule::in(SafeguardingAccess::handlers()->pluck('id')->push($case->handler_user_id)->filter()->all())],
            'referred_to' => ['nullable', 'required_if:status,referred', 'string', 'max:255'],
            'next_review_date' => ['nullable', 'date'],
            'outcome' => ['nullable', 'required_if:status,closed', 'string', 'max:10000'],
            'note' => ['nullable', 'string', 'max:10000'],
        ], ['referred_to.required_if' => 'Say who the case was referred to.', 'outcome.required_if' => 'Write the outcome before closing the case.'], ['handler_user_id' => 'case handler', 'next_review_date' => 'next review']);
        if ($data['status'] !== 'closed' && empty($data['next_review_date'])) {
            throw ValidationException::withMessages(['next_review_date' => 'An open case needs a date for its next review.']);
        }

        $from = $case->status;
        $note = $data['note'] ?? null;
        unset($data['note']);
        $data['closed_at'] = $data['status'] === 'closed' ? ($case->closed_at ?? now()) : null;
        if ($data['status'] === 'closed') {
            $data['next_review_date'] = null;
        }
        $case->fill($data);
        $changed = $case->isDirty();
        DB::transaction(function () use ($case, $from, $note, $request) {
            $case->save();
            $case->notes()->create(['user_id' => $request->user()->id, 'note' => $note, 'status_from' => $from !== $case->status ? $from : null, 'status_to' => $from !== $case->status ? $case->status : null]);
        });
        if ($case->wasChanged('handler_user_id') && $case->handler_user_id && (int) $case->handler_user_id !== (int) $request->user()->id) {
            $this->notifications->notify($case->handler, 'safeguarding', 'Safeguarding case '.$case->reference.' assigned to you', 'Open it to read it and plan the next step.', route('admin.safeguarding.cases.show', $case, false));
        }

        return back()->with('success', $changed || $note ? 'Case updated.' : 'Nothing changed.');
    }

    private function authorizeHandler(Request $request): void
    {
        abort_unless(SafeguardingAccess::ready() && SafeguardingAccess::handles($request->user()), 403);
    }

    /** Sign-off of the active safeguarding policies by the staff they are given to. */
    private function policy(): ?array
    {
        return $this->safe(function () {
            if (! Schema::hasTable('hr_policies') || ! Schema::hasTable('hr_policy_assignments')) {
                return null;
            }
            $ids = DB::table('hr_policies')->where('category', 'Safeguarding')->where('is_active', true)->pluck('id');
            if ($ids->isEmpty()) {
                return ['policies' => 0, 'assigned' => 0, 'signed' => 0, 'late' => 0];
            }
            $rows = DB::table('hr_policy_assignments')->whereIn('policy_id', $ids);

            return ['policies' => $ids->count(), 'assigned' => (clone $rows)->count(), 'signed' => (clone $rows)->where('status', 'approved')->count(),
                'late' => (clone $rows)->where('status', '!=', 'approved')->whereNotNull('due_date')->whereDate('due_date', '<', today())->count()];
        }, null);
    }

    private function safe(callable $callback, mixed $fallback): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            report($e);

            return $fallback;
        }
    }
}
