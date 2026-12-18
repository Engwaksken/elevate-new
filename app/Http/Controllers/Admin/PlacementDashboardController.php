<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\RoleDashboards;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * The Jobs & Placement dashboard: applications waiting on a decision, interviews and offers
 * coming up, employers to approve, jobs closing, and how many participants were placed. Every
 * figure is read defensively, so a missing table only hides it.
 */
class PlacementDashboardController extends Controller
{
    /** Application stages from first look to placement, in order. */
    private const PIPELINE = [
        'submitted' => 'New',
        'under_review' => 'Under review',
        'shortlisted' => 'Shortlisted',
        'interview' => 'Interview',
        'offer' => 'Offer',
        'hired' => 'Placed',
    ];

    /** Outcome types that count as a job or business for the participant. */
    private const EMPLOYMENT = [
        'new_wage_employment' => 'New job',
        'additional_wage_employment' => 'Additional job',
        'improved_wage_employment' => 'Better job',
        'new_self_employment' => 'New business',
        'additional_self_employment' => 'Additional business',
        'improved_self_employment' => 'Growing business',
        'other' => 'Other',
    ];

    public function __invoke(Request $request)
    {
        abort_unless(RoleDashboards::placement($request->user()), 403);
        $user = $request->user();
        $now = now();
        $jobs = fn () => DB::table('jobs')->whereNull('jobs.deleted_at');
        $applications = fn () => DB::table('job_applications');
        $yearStart = $now->copy()->startOfYear();

        $pipeline = $this->safe(fn () => $applications()->whereIn('status', array_keys(self::PIPELINE))
            ->groupBy('status')->selectRaw('status, count(*) as total')->pluck('total', 'status'), collect());
        $pipelineTotal = max(1, (int) $pipeline->max());

        $placedThisMonth = $this->count(fn () => $applications()->where('status', 'hired')->where('updated_at', '>=', $now->copy()->startOfMonth()));
        $placedLastMonth = $this->count(fn () => $applications()->where('status', 'hired')
            ->whereBetween('updated_at', [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->startOfMonth()]));

        $interviews = $this->safe(fn () => DB::table('job_interviews')
            ->join('job_applications', 'job_applications.id', '=', 'job_interviews.job_application_id')
            ->join('jobs', 'jobs.id', '=', 'job_applications.job_id')
            ->join('users', 'users.id', '=', 'job_applications.user_id')
            ->leftJoin('employers', 'employers.id', '=', 'jobs.employer_id')
            ->where('job_interviews.status', 'scheduled')
            ->whereBetween('job_interviews.scheduled_at', [$now->copy()->startOfDay(), $now->copy()->addDays(14)])
            ->orderBy('job_interviews.scheduled_at')->limit(10)
            ->get(['job_interviews.scheduled_at', 'job_interviews.venue', 'job_interviews.meeting_link', 'users.name as participant', 'jobs.title as job', 'employers.company_name as employer'])
            ->each(fn ($i) => $i->scheduled_at = Carbon::parse($i->scheduled_at)), collect());

        $closing = $this->safe(fn () => $jobs()->leftJoin('employers', 'employers.id', '=', 'jobs.employer_id')
            ->where('jobs.status', 'published')
            ->whereBetween('jobs.application_deadline', [$now->toDateString(), $now->copy()->addDays(14)->toDateString()])
            ->orderBy('jobs.application_deadline')->limit(8)
            ->get(['jobs.id', 'jobs.title', 'jobs.application_deadline', 'jobs.positions', 'employers.company_name as employer'])
            ->each(function ($job) {
                $job->applications = (int) DB::table('job_applications')->where('job_id', $job->id)->count();
                $job->application_deadline = Carbon::parse($job->application_deadline);
            }), collect());

        $employers = $this->safe(fn () => DB::table('employers')->join('jobs', 'jobs.employer_id', '=', 'employers.id')
            ->join('job_applications', 'job_applications.job_id', '=', 'jobs.id')
            ->where('job_applications.status', 'hired')->where('job_applications.updated_at', '>=', $yearStart)
            ->groupBy('employers.id', 'employers.company_name')->selectRaw('employers.company_name, count(*) as total')
            ->orderByDesc('total')->limit(6)->get(), collect());

        $outcomes = $this->safe(fn () => DB::table('participant_outcomes')->where('verification_status', 'verified')
            ->where(fn ($q) => $q->where('outcome_date', '>=', $yearStart->toDateString())->orWhere(fn ($q) => $q->whereNull('outcome_date')->where('verified_at', '>=', $yearStart)))
            ->groupBy('outcome_type')->selectRaw('outcome_type, count(*) as total')->pluck('total', 'outcome_type'), collect());

        return view('admin.placement.dashboard', [
            'priorities' => [
                ['New applications', (int) ($pipeline['submitted'] ?? 0), 'fa-inbox', $this->url($user, 'admin.jobs.applications.index', 'jobs.manage', ['status' => 'submitted']), 'warning'],
                ['Jobs awaiting approval', $this->count(fn () => $jobs()->whereIn('status', ['pending', 'pending_approval'])), 'fa-stamp', $this->url($user, 'admin.jobs.index', 'jobs.manage'), 'warning'],
                ['Employers awaiting approval', $this->count(fn () => DB::table('employers')->where('status', 'pending')), 'fa-building-circle-check', $this->url($user, 'admin.jobs.employers.index', 'employers.approve'), 'warning'],
                ['Outcomes to verify', $this->count(fn () => DB::table('participant_outcomes')->where('verification_status', 'submitted')), 'fa-user-check', $this->url($user, 'admin.jobs.outcomes.index', 'meal.view'), 'warning'],
            ],
            'figures' => [
                ['Placed this month', $placedThisMonth, 'fa-user-tie', $this->url($user, 'admin.jobs.applications.index', 'jobs.manage', ['status' => 'hired']), $placedLastMonth.' last month'],
                ['Placed this year', $this->count(fn () => $applications()->where('status', 'hired')->where('updated_at', '>=', $yearStart)), 'fa-trophy', $this->url($user, 'admin.jobs.applications.index', 'jobs.manage', ['status' => 'hired']), null],
                ['Open jobs', $this->count(fn () => $jobs()->where('status', 'published')), 'fa-briefcase', $this->url($user, 'admin.jobs.index', 'jobs.manage'),
                    $this->count(fn () => $jobs()->where('status', 'published')->where('published_at', '>=', $now->copy()->startOfMonth())).' posted this month'],
                ['Applications this month', $this->count(fn () => $applications()->where('applied_at', '>=', $now->copy()->startOfMonth())), 'fa-file-lines', $this->url($user, 'admin.jobs.applications.index', 'jobs.manage'), null],
                ['Approved employers', $this->count(fn () => DB::table('employers')->where('status', 'approved')), 'fa-building', $this->url($user, 'admin.jobs.employers.index', 'employers.approve'), null],
                ['Offers awaiting a reply', $this->count(fn () => DB::table('job_offers')->where('status', 'sent')), 'fa-envelope-open-text', $this->url($user, 'admin.jobs.applications.index', 'jobs.manage', ['status' => 'offer']), null],
            ],
            'pipeline' => collect(self::PIPELINE)->map(fn ($label, $status) => ['label' => $label, 'total' => (int) ($pipeline[$status] ?? 0),
                'width' => round(((int) ($pipeline[$status] ?? 0)) / $pipelineTotal * 100), 'url' => $this->url($user, 'admin.jobs.applications.index', 'jobs.manage', ['status' => $status])])->values(),
            'interviews' => $interviews,
            'closing' => $closing,
            'employers' => $employers,
            'outcomes' => collect(self::EMPLOYMENT)->map(fn ($label, $type) => ['label' => $label, 'total' => (int) ($outcomes[$type] ?? 0)])->filter(fn ($o) => $o['total'] > 0)->values(),
            'links' => array_values(array_filter([
                ['admin.jobs.index', 'Jobs', 'fa-briefcase', 'jobs.manage'], ['admin.jobs.applications.index', 'Applications', 'fa-file-lines', 'jobs.manage'],
                ['admin.jobs.employers.index', 'Employers', 'fa-building', 'employers.approve'], ['admin.jobs.outcomes.index', 'Outcomes', 'fa-circle-check', 'meal.view'],
                ['admin.reports.jobs-tracking', 'Jobs tracking', 'fa-chart-line', 'jobs.manage'],
            ], fn ($l) => $this->url($user, $l[0], $l[3]) !== null)),
        ]);
    }

    /** The page's address, or null when it does not exist or this person may not open it. */
    private function url($user, string $route, string $permission, array $query = []): ?string
    {
        if (! Route::has($route) || (! $user->isSuperAdmin() && ! $user->hasAnyPermission([$permission]))) {
            return null;
        }

        return route($route, $query);
    }

    private function count(callable $query): int
    {
        return (int) $this->safe(fn () => $query()->count(), 0);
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
