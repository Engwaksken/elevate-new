<?php

namespace App\Services\Meal;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Learning figures measured against enrolment:
 * - dropout rate = withdrawn or cancelled enrolments / all enrolments;
 * - attendance rate = present or late marks / (sessions held × learners
 *   still enrolled in that course), so learners never marked count as absent.
 */
class LearningDashboardService
{
    /** Enrolment statuses that count as a dropout. */
    public const DROPPED = ['withdrawn', 'cancelled', 'dropped', 'dropped_out'];

    /** Enrolment statuses of learners still on the course. */
    public const ACTIVE = ['enrolled', 'in_progress', 'active', 'pending'];

    public const ATTENDED = ['present', 'late'];

    /** @param array{course_id?:int|null,cohort_id?:int|null,from?:string|null,to?:string|null} $filters */
    public function build(array $filters): array
    {
        if (! $this->has('enrolments')) {
            return ['summary' => [], 'courses' => collect(), 'cohorts' => collect(), 'months' => collect(), 'at_risk' => collect(), 'statuses' => []];
        }

        $courses = $this->byCourse($filters);

        $enrolled = (int) $courses->sum('enrolled');
        $dropped = (int) $courses->sum('dropped');
        $expected = (int) $courses->sum('expected');
        $attended = (int) $courses->sum('attended');

        return [
            'summary' => [
                'enrolled' => $enrolled,
                'active' => (int) $courses->sum('active'),
                'completed' => (int) $courses->sum('completed'),
                'dropped' => $dropped,
                'failed' => (int) $courses->sum('failed'),
                'dropout_rate' => $enrolled ? round($dropped / $enrolled * 100, 1) : null,
                'completion_rate' => $enrolled ? round($courses->sum('completed') / $enrolled * 100, 1) : null,
                'sessions' => (int) $courses->sum('sessions'),
                'attended' => $attended,
                'expected' => $expected,
                'attendance_rate' => $expected ? round(min($attended / $expected * 100, 100), 1) : null,
                'absent' => (int) $courses->sum('absent'),
                'excused' => (int) $courses->sum('excused'),
            ],
            'statuses' => $this->statusBreakdown($filters),
            'courses' => $courses->sortByDesc('enrolled')->values(),
            'cohorts' => $this->byCohort($filters),
            'months' => $this->months($filters),
            'at_risk' => $this->atRisk($filters),
        ];
    }

    /** One row per course: enrolment funnel, dropouts and attendance. */
    public function byCourse(array $filters): Collection
    {
        $enrolments = $this->enrolments($filters)
            ->select('enrolments.course_id', 'enrolments.status', DB::raw('count(*) as total'))
            ->groupBy('enrolments.course_id', 'enrolments.status')->get()->groupBy('course_id');

        $sessions = $this->sessions($filters)->select('course_id', DB::raw('count(*) as total'))->groupBy('course_id')->pluck('total', 'course_id');
        $marks = $this->marks($filters)
            ->select('attendance_sessions.course_id', 'attendance_records.status', DB::raw('count(*) as total'))
            ->groupBy('attendance_sessions.course_id', 'attendance_records.status')->get()->groupBy('course_id');

        $titles = $this->has('courses') ? DB::table('courses')->pluck('title', 'id') : collect();
        $ids = $enrolments->keys()->merge($sessions->keys())->unique()->filter();

        return $ids->map(function ($courseId) use ($enrolments, $sessions, $marks, $titles) {
            $byStatus = ($enrolments[$courseId] ?? collect())->pluck('total', 'status')->map(fn ($n) => (int) $n);
            $byMark = ($marks[$courseId] ?? collect())->pluck('total', 'status')->map(fn ($n) => (int) $n);

            return $this->row([
                'id' => (int) $courseId,
                'name' => $titles[$courseId] ?? 'Course #'.$courseId,
            ], $byStatus, (int) ($sessions[$courseId] ?? 0), $byMark);
        })->values();
    }

    /** One row per cohort. Sessions without a cohort count for every cohort of their course. */
    public function byCohort(array $filters): Collection
    {
        if (! $this->has('cohorts')) {
            return collect();
        }

        $enrolments = $this->enrolments($filters)->whereNotNull('enrolments.cohort_id')
            ->select('enrolments.cohort_id', 'enrolments.course_id', 'enrolments.status', DB::raw('count(*) as total'))
            ->groupBy('enrolments.cohort_id', 'enrolments.course_id', 'enrolments.status')->get();

        $sessions = $this->sessions($filters)->select('course_id', 'cohort_id', DB::raw('count(*) as total'))->groupBy('course_id', 'cohort_id')->get();
        $marks = $this->marks($filters)->whereNotNull('enrolments_cohort.cohort_id')
            ->join('enrolments as enrolments_cohort', function ($join) {
                $join->on('enrolments_cohort.user_id', '=', 'attendance_records.user_id')
                    ->on('enrolments_cohort.course_id', '=', 'attendance_sessions.course_id');
            })
            ->select('enrolments_cohort.cohort_id', 'attendance_records.status', DB::raw('count(*) as total'))
            ->groupBy('enrolments_cohort.cohort_id', 'attendance_records.status')->get()->groupBy('cohort_id');

        $names = DB::table('cohorts')->pluck('name', 'id');

        return $enrolments->groupBy('cohort_id')->map(function (Collection $rows, $cohortId) use ($sessions, $marks, $names) {
            $byStatus = $rows->groupBy('status')->map(fn ($r) => (int) $r->sum('total'));
            $active = $rows->whereIn('status', self::ACTIVE)->groupBy('course_id')->map(fn ($r) => (int) $r->sum('total'));

            // Expected marks: each course's sessions for this cohort (or for everyone) × its active learners.
            $sessionCount = 0;
            $expected = 0;
            foreach ($rows->pluck('course_id')->unique() as $courseId) {
                $held = (int) $sessions->where('course_id', $courseId)->filter(fn ($s) => $s->cohort_id === null || (int) $s->cohort_id === (int) $cohortId)->sum('total');
                $sessionCount += $held;
                $expected += $held * ($active[$courseId] ?? 0);
            }

            $row = $this->row(['id' => (int) $cohortId, 'name' => $names[$cohortId] ?? 'Cohort #'.$cohortId], $byStatus, $sessionCount, ($marks[$cohortId] ?? collect())->pluck('total', 'status')->map(fn ($n) => (int) $n));
            $row['expected'] = $expected;
            $row['attendance_rate'] = $expected ? round(min($row['attended'] / $expected * 100, 100), 1) : null;

            return $row;
        })->sortByDesc('enrolled')->values();
    }

    /** Last six months: new enrolments, dropouts (by last update) and attendance. */
    public function months(array $filters): Collection
    {
        $start = now()->startOfMonth()->subMonths(5);

        return collect(range(0, 5))->map(function (int $i) use ($start, $filters) {
            $from = $start->copy()->addMonths($i);
            $to = $from->copy()->endOfMonth();
            $inMonth = fn ($q, $column) => $q->whereBetween($column, [$from, $to]);

            $new = $inMonth($this->enrolments($filters, false), DB::raw('coalesce(enrolments.enrolled_at, enrolments.created_at)'))->count();
            $dropped = $inMonth($this->enrolments($filters, false)->whereIn('enrolments.status', self::DROPPED), 'enrolments.updated_at')->count();
            $marks = $this->marks($filters, false)->whereBetween('attendance_sessions.session_date', [$from->toDateString(), $to->toDateString()]);
            $attended = (clone $marks)->whereIn('attendance_records.status', self::ATTENDED)->count();
            $recorded = (clone $marks)->count();

            return [
                'label' => $from->format('M Y'),
                'enrolled' => $new,
                'dropped' => $dropped,
                'sessions' => $this->sessions($filters, false)->whereBetween('session_date', [$from->toDateString(), $to->toDateString()])->count(),
                'attendance_rate' => $recorded ? round($attended / $recorded * 100, 1) : null,
            ];
        });
    }

    /**
     * Learners still enrolled who attended under half of their course's
     * sessions (at least three held), lowest first.
     */
    public function atRisk(array $filters, int $limit = 25): Collection
    {
        if (! $this->has('attendance_sessions') || ! $this->has('attendance_records')) {
            return collect();
        }

        $held = $this->sessions($filters)->select('course_id', DB::raw('count(*) as total'))->groupBy('course_id')->pluck('total', 'course_id');
        $attended = $this->marks($filters)->whereIn('attendance_records.status', self::ATTENDED)
            ->select('attendance_records.user_id', 'attendance_sessions.course_id', DB::raw('count(*) as total'))
            ->groupBy('attendance_records.user_id', 'attendance_sessions.course_id')->get()
            ->keyBy(fn ($r) => $r->user_id.':'.$r->course_id);

        return $this->enrolments($filters)->whereIn('enrolments.status', self::ACTIVE)
            ->whereIn('enrolments.course_id', $held->filter(fn ($n) => $n >= 3)->keys())
            ->leftJoin('users', 'users.id', '=', 'enrolments.user_id')
            ->leftJoin('courses', 'courses.id', '=', 'enrolments.course_id')
            ->select('enrolments.id', 'enrolments.user_id', 'enrolments.course_id', 'enrolments.progress_percent', 'users.name', 'users.email', 'courses.title')
            ->limit(5000)->get()
            ->map(function ($e) use ($held, $attended) {
                $sessions = (int) ($held[$e->course_id] ?? 0);
                $came = (int) ($attended[$e->user_id.':'.$e->course_id]->total ?? 0);

                return [
                    'enrolment_id' => $e->id,
                    'name' => $e->name,
                    'email' => $e->email,
                    'course' => $e->title,
                    'attended' => $came,
                    'sessions' => $sessions,
                    'rate' => $sessions ? round($came / $sessions * 100, 1) : null,
                    'progress' => (float) $e->progress_percent,
                ];
            })
            ->filter(fn ($r) => $r['rate'] !== null && $r['rate'] < 50)
            ->sortBy('rate')->take($limit)->values();
    }

    private function statusBreakdown(array $filters): array
    {
        return $this->enrolments($filters)->select('enrolments.status', DB::raw('count(*) as total'))->groupBy('enrolments.status')
            ->pluck('total', 'status')->map(fn ($n) => (int) $n)->sortDesc()->all();
    }

    /** Shared row shape for a course or cohort. */
    private function row(array $base, Collection $byStatus, int $sessions, Collection $byMark): array
    {
        $enrolled = (int) $byStatus->sum();
        $dropped = (int) $byStatus->only(self::DROPPED)->sum();
        $active = (int) $byStatus->only(self::ACTIVE)->sum();
        $attended = (int) $byMark->only(self::ATTENDED)->sum();
        $expected = $sessions * $active;

        return $base + [
            'enrolled' => $enrolled,
            'active' => $active,
            'completed' => (int) ($byStatus['completed'] ?? 0),
            'failed' => (int) ($byStatus['failed'] ?? 0),
            'dropped' => $dropped,
            'dropout_rate' => $enrolled ? round($dropped / $enrolled * 100, 1) : null,
            'sessions' => $sessions,
            'attended' => $attended,
            'absent' => (int) ($byMark['absent'] ?? 0),
            'excused' => (int) ($byMark['excused'] ?? 0),
            'expected' => $expected,
            'attendance_rate' => $expected ? round(min($attended / $expected * 100, 100), 1) : null,
        ];
    }

    private function enrolments(array $filters, bool $withDates = true)
    {
        // Reports date sessions only: every learner enrolled counts against the period's sessions.
        $withDates = $withDates && empty($filters['dates_for_sessions_only']);

        return DB::table('enrolments')
            ->when($filters['course_id'] ?? null, fn ($q, $id) => $q->where('enrolments.course_id', $id))
            ->when($filters['cohort_id'] ?? null, fn ($q, $id) => $q->where('enrolments.cohort_id', $id))
            ->when($withDates && ($filters['from'] ?? null), fn ($q) => $q->whereRaw('coalesce(enrolments.enrolled_at, enrolments.created_at) >= ?', [Carbon::parse($filters['from'])->startOfDay()]))
            ->when($withDates && ($filters['to'] ?? null), fn ($q) => $q->whereRaw('coalesce(enrolments.enrolled_at, enrolments.created_at) <= ?', [Carbon::parse($filters['to'])->endOfDay()]));
    }

    private function sessions(array $filters, bool $withDates = true)
    {
        if (! $this->has('attendance_sessions')) {
            return DB::table('enrolments')->whereRaw('1 = 0');
        }

        return DB::table('attendance_sessions')
            ->when($filters['course_id'] ?? null, fn ($q, $id) => $q->where('attendance_sessions.course_id', $id))
            ->when($filters['cohort_id'] ?? null, fn ($q, $id) => $q->where(fn ($w) => $w->whereNull('attendance_sessions.cohort_id')->orWhere('attendance_sessions.cohort_id', $id)))
            ->when($withDates && ($filters['from'] ?? null), fn ($q, $d) => $q->whereDate('attendance_sessions.session_date', '>=', $d))
            ->when($withDates && ($filters['to'] ?? null), fn ($q, $d) => $q->whereDate('attendance_sessions.session_date', '<=', $d));
    }

    private function marks(array $filters, bool $withDates = true)
    {
        if (! $this->has('attendance_records')) {
            return DB::table('enrolments')->whereRaw('1 = 0');
        }

        return $this->sessions($filters, $withDates)->join('attendance_records', 'attendance_records.attendance_session_id', '=', 'attendance_sessions.id');
    }

    private function has(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }
}
