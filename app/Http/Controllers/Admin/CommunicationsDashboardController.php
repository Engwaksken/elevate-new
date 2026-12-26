<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\RoleDashboards;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The Communications Lead's dashboard: what is waiting to go out, the events coming up and how
 * well they fill, stories cleared for public use, website pages with unpublished changes and
 * what participants say. Every figure is read defensively, so a missing table only hides it.
 */
class CommunicationsDashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless(RoleDashboards::communications($request->user()), 403);
        $now = now();
        $events = fn () => DB::table('events')->whereNull('deleted_at');
        $since = $now->copy()->subDays(90);

        $upcoming = $this->safe(fn () => $events()->where('starts_at', '>=', $now)->where('starts_at', '<', $now->copy()->addDays(30))
            ->orderBy('starts_at')->limit(12)->get(['id', 'title', 'starts_at', 'venue', 'delivery_mode', 'capacity', 'is_published'])
            ->map(function ($e) {
                $e->registrations = (int) DB::table('event_registrations')->where('event_id', $e->id)->where('status', '!=', 'cancelled')->count();
                $e->starts_at = Carbon::parse($e->starts_at);

                return $e;
            }), collect());

        $ratings = $this->safe(function () use ($since) {
            $rows = collect();
            foreach (['event_feedback_responses', 'course_feedback_responses'] as $table) {
                if (Schema::hasTable($table)) {
                    $rows = $rows->concat(DB::table($table)->where('submitted_at', '>=', $since)->pluck('overall_rating'));
                }
            }

            return ['count' => $rows->count(), 'average' => $rows->count() ? round($rows->avg(), 1) : null, 'low' => $rows->filter(fn ($r) => $r <= 2)->count()];
        }, ['count' => 0, 'average' => null, 'low' => 0]);

        $thisMonth = $this->count(fn () => DB::table('event_registrations')->where('created_at', '>=', $now->copy()->startOfMonth()));
        $lastMonth = $this->count(fn () => DB::table('event_registrations')->whereBetween('created_at', [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->startOfMonth()]));

        return view('admin.communications.dashboard', [
            'priorities' => [
                ['Unpublished upcoming events', $this->count(fn () => $events()->where('is_published', false)->where('starts_at', '>=', $now)), 'fa-eye-slash', $this->url('admin.events.index'), 'warning'],
                ['Website pages with unpublished changes', $this->count(fn () => DB::table('cms_pages')->where(fn ($q) => $q->whereNull('published_at')->orWhereColumn('updated_at', '>', 'published_at'))), 'fa-pen-to-square', $this->url('admin.cms.index'), 'warning'],
                ['Stories awaiting review', $this->count(fn () => DB::table('success_stories')->whereNull('deleted_at')->where('status', 'submitted')), 'fa-hourglass-half', $this->url('admin.meal.stories.index'), 'warning'],
                ['Low ratings in 90 days', $ratings['low'], 'fa-face-frown', $this->url('admin.participant-feedback.index'), 'danger'],
            ],
            'figures' => [
                ['Events in the next 7 days', $this->count(fn () => $events()->whereBetween('starts_at', [$now, $now->copy()->addDays(7)])), 'fa-calendar-day', $this->url('admin.events.index')],
                ['Registrations this month', $thisMonth, 'fa-ticket', $this->url('admin.events.people'), $lastMonth ? $lastMonth.' last month' : null],
                ['Stories cleared for public use', $this->count(fn () => DB::table('success_stories')->whereNull('deleted_at')->where('status', 'approved')->where('consent_obtained', true)->where('consent_scope', 'public')), 'fa-star', $this->url('admin.meal.stories.index')],
                ['Average rating, 90 days', $ratings['average'] !== null ? $ratings['average'].' / 5' : '-', 'fa-star-half-stroke', $this->url('admin.participant-feedback.index'), $ratings['count'].' responses'],
                ['New participants this month', $this->count(fn () => DB::table('users')->where('user_type', 'participant')->where('created_at', '>=', $now->copy()->startOfMonth())), 'fa-user-plus', $this->url('admin.participants.index')],
            ],
            'upcoming' => $upcoming,
            'stories' => $this->safe(fn () => DB::table('success_stories')->whereNull('deleted_at')->where('status', 'approved')->where('consent_obtained', true)->where('consent_scope', 'public')
                ->orderByDesc('updated_at')->limit(6)->get(['id', 'title', 'participant_name', 'anonymise', 'location', 'story_date']), collect()),
            'pages' => $this->safe(fn () => DB::table('cms_pages')->where(fn ($q) => $q->whereNull('published_at')->orWhereColumn('updated_at', '>', 'published_at'))
                ->orderByDesc('updated_at')->limit(6)->get(['slug', 'title', 'updated_at', 'published_at']), collect()),
            'popular' => $this->safe(fn () => DB::table('event_registrations')->join('events', 'events.id', '=', 'event_registrations.event_id')->whereNull('events.deleted_at')
                ->where('event_registrations.created_at', '>=', $since)->groupBy('events.id', 'events.title')->selectRaw('events.title, count(*) as total')->orderByDesc('total')->limit(5)->get(), collect()),
            'links' => array_values(array_filter([
                ['admin.cms.index', 'Website content', 'fa-globe'], ['admin.events.index', 'Events', 'fa-calendar-days'], ['admin.events.calendar', 'Events calendar', 'fa-calendar'],
                ['admin.meal.stories.index', 'Success stories', 'fa-star'], ['admin.participant-feedback.index', 'Participant feedback', 'fa-comments'], ['admin.notifications.index', 'Send a notification', 'fa-bullhorn'],
                ...(\App\Support\GreetingAccess::manages($request->user()) ? [['admin.greetings.index', 'Birthday & holiday messages', 'fa-cake-candles']] : []),
            ], fn ($l) => Route::has($l[0]))),
        ]);
    }

    private function url(string $route): ?string
    {
        return Route::has($route) ? route($route) : null;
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
