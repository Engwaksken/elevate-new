<?php

namespace App\Services\Meal;

use App\Models\CourseCall;
use App\Models\MealReport;
use App\Models\SuccessStory;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Throwable;

/**
 * Builds MEAL reports as a list of sections, so one page, one PDF and the
 * mobile app can show any report. A section is one of:
 *   ['kind' => 'cards', 'cards' => [[label, value, note], ...]]
 *   ['kind' => 'table', 'columns' => [...], 'rows' => [[...], ...]]
 *   ['kind' => 'stories', 'stories' => [...]]
 * Every section has 'key', 'title' and an optional 'note'.
 */
class MealReportService
{
    public const TYPES = [
        'monthly' => ['label' => 'Monthly report', 'periodic' => 'month', 'icon' => 'fa-calendar-day',
            'description' => 'Everything delivered in one month: reach, learning, course calls, outcomes, indicators, stories.'],
        'quarterly' => ['label' => 'Quarterly report', 'periodic' => 'quarter', 'icon' => 'fa-calendar-week',
            'description' => 'The same full picture for a quarter, for donors and the board.'],
        'annual' => ['label' => 'Annual report', 'periodic' => 'year', 'icon' => 'fa-calendar',
            'description' => 'The year in review with indicator performance and stories of change.'],
        'course_call' => ['label' => 'Course call report', 'periodic' => null, 'icon' => 'fa-bullhorn',
            'description' => 'Applications, selection, enrolment and who applied, per course call.'],
        'success_stories' => ['label' => 'Success stories', 'periodic' => null, 'icon' => 'fa-star',
            'description' => 'Approved stories of change with participant consent.'],
        'indicator_performance' => ['label' => 'Indicator performance (IPTT)', 'periodic' => null, 'icon' => 'fa-chart-line',
            'description' => 'Baseline, target, actual and achievement for every indicator.'],
        'reach' => ['label' => 'Reach and disaggregation', 'periodic' => null, 'icon' => 'fa-people-group',
            'description' => 'Who was reached: gender, age, disability and district.'],
        'learning' => ['label' => 'Learning, attendance and dropouts', 'periodic' => null, 'icon' => 'fa-user-graduate',
            'description' => 'Enrolment, attendance and dropout rates by course.'],
        'outcomes' => ['label' => 'Participant outcomes', 'periodic' => null, 'icon' => 'fa-briefcase',
            'description' => 'Verified jobs, businesses and income changes.'],
        'programmes' => ['label' => 'Programme and project status', 'periodic' => null, 'icon' => 'fa-diagram-project',
            'description' => 'Progress, targets and activities for each programme and project.'],
    ];

    /** Sections in each report type. */
    private const SECTIONS = [
        'monthly' => ['headline', 'reach', 'learning', 'course_calls', 'outcomes', 'indicators', 'programmes', 'engagement', 'surveys', 'stories'],
        'quarterly' => ['headline', 'reach', 'learning', 'course_calls', 'outcomes', 'indicators', 'programmes', 'engagement', 'surveys', 'stories'],
        'annual' => ['headline', 'reach', 'learning', 'course_calls', 'outcomes', 'indicators', 'programmes', 'engagement', 'surveys', 'stories'],
        'course_call' => ['course_calls', 'course_call_detail'],
        'success_stories' => ['stories'],
        'indicator_performance' => ['indicators'],
        'reach' => ['reach'],
        'learning' => ['learning'],
        'outcomes' => ['outcomes'],
        'programmes' => ['programmes'],
    ];

    public const ATTENDED_EVENT = ['present', 'late', 'attended', 'checked_in'];

    public function __construct(
        private MealDashboardService $meal,
        private LearningDashboardService $learning,
    ) {}

    /**
     * The period a report covers. Periodic types snap to the month, quarter
     * or year holding $date; others use $from/$to (default: this year).
     *
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    public function period(string $type, ?string $date = null, ?string $from = null, ?string $to = null): array
    {
        $unit = self::TYPES[$type]['periodic'] ?? null;
        $at = $date ? Carbon::parse($date) : now();

        return match ($unit) {
            'month' => [$at->copy()->startOfMonth(), $at->copy()->endOfMonth(), $at->format('F Y')],
            'quarter' => [$at->copy()->startOfQuarter(), $at->copy()->endOfQuarter(), 'Q'.$at->quarter.' '.$at->year],
            'year' => [$at->copy()->startOfYear(), $at->copy()->endOfYear(), (string) $at->year],
            default => (function () use ($from, $to) {
                $start = $from ? Carbon::parse($from)->startOfDay() : now()->startOfYear();
                $end = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();

                return [$start, $end, $start->format('d M Y').' – '.$end->format('d M Y')];
            })(),
        };
    }

    /** Create (or, for a draft, refresh) a report. */
    public function generate(string $type, Carbon $start, Carbon $end, string $label, array $filters = [], ?User $by = null, bool $auto = false, ?MealReport $report = null): MealReport
    {
        if (! isset(self::TYPES[$type])) {
            throw new InvalidArgumentException("Unknown report type [{$type}].");
        }

        $title = self::TYPES[$type]['label'].' – '.$label;
        if ($type === 'course_call' && ! empty($filters['course_call_id'])) {
            $title = 'Course call report – '.(CourseCall::whereKey($filters['course_call_id'])->value('title') ?? 'Call').' ('.$label.')';
        }

        $report ??= new MealReport(['narrative' => array_fill_keys(array_keys(MealReport::NARRATIVE), '')]);
        $report->fill([
            'type' => $type,
            'title' => $title,
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'period_label' => $label,
            'filters' => array_filter($filters),
            'data' => ['sections' => $this->build($type, $start, $end, $filters), 'generated_for' => $label],
            'auto_generated' => $auto,
            'generated_at' => now(),
        ]);
        if ($by && ! $report->generated_by) {
            $report->generated_by = $by->id;
        }
        $report->save();

        return $report;
    }

    /** @return list<array> */
    public function build(string $type, Carbon $start, Carbon $end, array $filters = []): array
    {
        $sections = [];
        foreach (self::SECTIONS[$type] ?? [] as $key) {
            try {
                $section = $this->{'section'.str_replace('_', '', ucwords($key, '_'))}($start, $end, $filters);
            } catch (Throwable $e) {
                report($e);
                $section = ['title' => ucfirst(str_replace('_', ' ', $key)), 'kind' => 'cards', 'cards' => [], 'note' => 'This section could not be prepared.'];
            }
            if ($section) {
                $sections[] = ['key' => $key] + $section;
            }
        }

        return $sections;
    }

    private function sectionHeadline(Carbon $start, Carbon $end): array
    {
        $enrolled = $this->count('enrolments', fn ($q) => $this->between($q, DB::raw('coalesce(enrolled_at, created_at)'), $start, $end));
        $completed = $this->count('enrolments', fn ($q) => $q->where('status', 'completed')->whereBetween('completed_at', [$start, $end]));
        $dropped = $this->count('enrolments', fn ($q) => $q->whereIn('status', LearningDashboardService::DROPPED)->whereBetween('updated_at', [$start, $end]));
        $learning = $this->learning->build(['from' => $start->toDateString(), 'to' => $end->toDateString(), 'dates_for_sessions_only' => true])['summary'] ?? [];

        return [
            'title' => 'Headline results',
            'kind' => 'cards',
            'cards' => [
                ['New participants', $this->count('users', fn ($q) => $q->where('user_type', 'participant')->whereBetween('created_at', [$start, $end])), 'Registered in the period'],
                ['New enrolments', $enrolled, null],
                ['Completions', $completed, null],
                ['Dropouts', $dropped, 'Withdrawn or cancelled'],
                ['Attendance rate', $this->pct($learning['attendance_rate'] ?? null), 'Of sessions held in the period'],
                ['Certificates issued', $this->count('certificates', fn ($q) => $q->whereBetween('created_at', [$start, $end])), null],
                ['Verified outcomes', $this->count('participant_outcomes', fn ($q) => $q->where('verification_status', 'verified')->whereBetween(DB::raw('coalesce(outcome_date, created_at)'), [$start->toDateString(), $end->toDateString().' 23:59:59'])), 'Jobs, businesses, income'],
                ['Success stories', $this->has('success_stories') ? SuccessStory::reportable()->whereBetween(DB::raw('coalesce(story_date, created_at)'), [$start->toDateString(), $end->toDateString().' 23:59:59'])->count() : 0, 'Approved with consent'],
            ],
        ];
    }

    /** Reach: participants enrolled in the period, by gender, age, disability and district. */
    private function sectionReach(Carbon $start, Carbon $end): array
    {
        if (! $this->has('enrolments')) {
            return ['title' => 'Reach and disaggregation', 'kind' => 'cards', 'cards' => []];
        }

        $userIds = DB::table('enrolments')->where(fn ($q) => $this->between($q, DB::raw('coalesce(enrolled_at, created_at)'), $start, $end))->distinct()->pluck('user_id');
        $profiles = $this->has('profiles') ? DB::table('profiles')->whereIn('user_id', $userIds)->get(['user_id', 'gender', 'date_of_birth', 'is_pwd', 'district']) : collect();
        $total = $userIds->count();

        $gender = $profiles->groupBy(fn ($p) => ucfirst(strtolower(trim((string) $p->gender))) ?: 'Not recorded')->map->count();
        $age = $profiles->groupBy(function ($p) use ($end) {
            if (! $p->date_of_birth) {
                return 'Not recorded';
            }
            $years = Carbon::parse($p->date_of_birth)->diffInYears($end);

            return match (true) { $years < 18 => 'Under 18', $years <= 24 => '18–24', $years <= 35 => '25–35', default => 'Over 35' };
        })->map->count();
        $pwd = $profiles->filter(fn ($p) => (bool) $p->is_pwd)->count();
        $districts = $profiles->groupBy(fn ($p) => trim((string) $p->district) ?: 'Not recorded')->map->count()->sortDesc()->take(10);

        $rows = [];
        $add = function (string $group, Collection $counts) use (&$rows, $total) {
            foreach ($counts->sortKeys() as $label => $n) {
                $rows[] = [$group, $label, $n, $this->pct($total ? $n / $total * 100 : null)];
            }
        };
        $add('Gender', $gender);
        $add('Age', $age);
        $rows[] = ['Disability', 'Persons with disability', $pwd, $this->pct($total ? $pwd / $total * 100 : null)];
        $add('District (top 10)', $districts);
        $missing = $total - $profiles->count();
        if ($missing > 0) {
            $rows[] = ['Profile', 'No profile on record', $missing, $this->pct($missing / $total * 100)];
        }

        return [
            'title' => 'Reach and disaggregation',
            'kind' => 'table',
            'note' => number_format($total).' participants enrolled in the period.',
            'columns' => ['Group', 'Category', 'Participants', 'Share'],
            'rows' => $rows,
        ];
    }

    private function sectionLearning(Carbon $start, Carbon $end): array
    {
        $data = $this->learning->build(['from' => $start->toDateString(), 'to' => $end->toDateString(), 'dates_for_sessions_only' => true]);
        $s = $data['summary'] ?? [];

        return [
            'title' => 'Learning, attendance and dropouts',
            'kind' => 'table',
            'note' => sprintf(
                'Attendance %s of %s expected marks across %s sessions held in the period. Dropout rate %s of %s learners enrolled (all time).',
                $this->pct($s['attendance_rate'] ?? null), number_format($s['expected'] ?? 0), number_format($s['sessions'] ?? 0),
                $this->pct($s['dropout_rate'] ?? null), number_format($s['enrolled'] ?? 0)
            ),
            'columns' => ['Course', 'Enrolled', 'Still learning', 'Completed', 'Dropped out', 'Dropout rate', 'Sessions in period', 'Attendance rate'],
            'rows' => collect($data['courses'] ?? [])->map(fn ($c) => [
                $c['name'], $c['enrolled'], $c['active'], $c['completed'], $c['dropped'], $this->pct($c['dropout_rate']), $c['sessions'], $c['sessions'] ? $this->pct($c['attendance_rate']) : '—',
            ])->values()->all(),
        ];
    }

    /** Calls open at any point in the period, with their selection funnel. */
    private function sectionCourseCalls(Carbon $start, Carbon $end, array $filters = []): array
    {
        if (! $this->has('course_calls')) {
            return ['title' => 'Course calls', 'kind' => 'cards', 'cards' => []];
        }

        $calls = CourseCall::query()
            ->when($filters['course_call_id'] ?? null, fn ($q, $id) => $q->whereKey($id), fn ($q) => $q
                ->where(fn ($w) => $w->whereNull('opens_at')->orWhere('opens_at', '<=', $end))
                ->where(fn ($w) => $w->whereNull('closes_at')->orWhere('closes_at', '>=', $start))
                ->where('status', '!=', 'draft'))
            ->orderBy('opens_at')->get();

        $counts = $this->has('course_applications') && $calls->isNotEmpty()
            ? DB::table('course_applications')->whereIn('course_call_id', $calls->pluck('id'))
                ->select('course_call_id', 'status', DB::raw('count(*) as n'), DB::raw('sum(case when enrolled_at is not null then 1 else 0 end) as enrolled'))
                ->groupBy('course_call_id', 'status')->get()->groupBy('course_call_id')
            : collect();

        $rows = $calls->map(function (CourseCall $call) use ($counts) {
            $by = ($counts[$call->id] ?? collect())->keyBy('status');
            $n = fn (string $s) => (int) ($by[$s]->n ?? 0);
            $total = (int) ($counts[$call->id] ?? collect())->where('status', '!=', 'draft')->sum('n');
            $enrolled = (int) ($counts[$call->id] ?? collect())->sum('enrolled');

            return [
                $call->title,
                ucfirst((string) $call->status),
                ($call->opens_at?->format('d M Y') ?? '—').' – '.($call->closes_at?->format('d M Y') ?? '—'),
                $call->available_slots ?: '—',
                $total,
                $n('shortlisted'),
                $n('approved'),
                $n('waitlisted'),
                $n('rejected'),
                $enrolled,
                $call->available_slots ? $this->pct(min($n('approved') / $call->available_slots * 100, 999)) : '—',
                $this->pct($total ? $enrolled / $total * 100 : null),
            ];
        })->values()->all();

        return [
            'title' => 'Course calls',
            'kind' => 'table',
            'note' => count($rows).' course call(s) open during the period. Fill rate = approved ÷ slots; conversion = enrolled ÷ applications.',
            'columns' => ['Call', 'Status', 'Open', 'Slots', 'Applications', 'Shortlisted', 'Approved', 'Waitlisted', 'Rejected', 'Enrolled', 'Fill rate', 'Conversion'],
            'rows' => $rows,
        ];
    }

    /** Who applied: gender, age and district of applicants to the selected calls. */
    private function sectionCourseCallDetail(Carbon $start, Carbon $end, array $filters = []): ?array
    {
        if (! $this->has('course_applications')) {
            return null;
        }

        $applications = DB::table('course_applications')
            ->where('status', '!=', 'draft')
            ->when($filters['course_call_id'] ?? null, fn ($q, $id) => $q->where('course_call_id', $id),
                fn ($q) => $q->whereBetween(DB::raw('coalesce(submitted_at, created_at)'), [$start, $end]))
            ->get(['user_id', 'status', 'application_score']);

        if ($applications->isEmpty()) {
            return ['title' => 'Who applied', 'kind' => 'cards', 'cards' => [], 'note' => 'No applications in this period.'];
        }

        $profiles = $this->has('profiles') ? DB::table('profiles')->whereIn('user_id', $applications->pluck('user_id'))->get()->keyBy('user_id') : collect();
        $groups = [
            'Gender' => fn ($p) => ucfirst(strtolower(trim((string) ($p->gender ?? '')))) ?: 'Not recorded',
            'Disability' => fn ($p) => $p && $p->is_pwd ? 'Persons with disability' : 'No disability recorded',
            'District' => fn ($p) => trim((string) ($p->district ?? '')) ?: 'Not recorded',
        ];

        $rows = [];
        foreach ($groups as $group => $classify) {
            $byCategory = $applications->groupBy(fn ($a) => $classify($profiles[$a->user_id] ?? null));
            foreach ($byCategory->sortKeys()->take($group === 'District' ? 10 : 50) as $category => $apps) {
                $rows[] = [$group, $category, $apps->count(), $apps->where('status', 'approved')->count(),
                    $this->pct($apps->count() ? $apps->where('status', 'approved')->count() / $apps->count() * 100 : null)];
            }
        }

        $scores = $applications->pluck('application_score')->filter(fn ($v) => $v !== null);

        return [
            'title' => 'Who applied',
            'kind' => 'table',
            'note' => number_format($applications->count()).' applications'.($scores->isNotEmpty() ? '; average application score '.round($scores->avg(), 1) : '').'.',
            'columns' => ['Group', 'Category', 'Applied', 'Approved', 'Approval rate'],
            'rows' => $rows,
        ];
    }

    private function sectionOutcomes(Carbon $start, Carbon $end): array
    {
        if (! $this->has('participant_outcomes')) {
            return ['title' => 'Participant outcomes', 'kind' => 'cards', 'cards' => []];
        }

        $rows = DB::table('participant_outcomes')
            ->where('verification_status', 'verified')
            ->whereBetween(DB::raw('coalesce(outcome_date, created_at)'), [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->select('outcome_type', 'income_currency', DB::raw('count(*) as n'), DB::raw('avg(income_amount) as income'))
            ->groupBy('outcome_type', 'income_currency')->get();

        return [
            'title' => 'Participant outcomes (verified)',
            'kind' => 'table',
            'note' => number_format($rows->sum('n')).' verified outcomes in the period. '
                .number_format($this->count('participant_outcomes', fn ($q) => $q->where('verification_status', 'submitted'))).' more are waiting for verification.',
            'columns' => ['Outcome', 'Participants', 'Average income'],
            'rows' => $rows->map(fn ($r) => [
                ucfirst(str_replace('_', ' ', (string) $r->outcome_type)),
                (int) $r->n,
                $r->income !== null ? ($r->income_currency ?: '').' '.number_format((float) $r->income) : '—',
            ])->values()->all(),
        ];
    }

    /** Indicator performance tracking table: actual in the period and cumulative. */
    private function sectionIndicators(Carbon $start, Carbon $end): array
    {
        $progress = $this->meal->indicatorProgress();
        $inPeriod = $this->has('indicator_results')
            ? DB::table('indicator_results')->where('verification_status', 'verified')->whereNotNull('actual_numeric')
                ->whereBetween(DB::raw('coalesce(verified_at, created_at)'), [$start, $end])
                ->orderBy('verified_at')->orderBy('id')->get()->groupBy('indicator_id')->map(fn ($r) => (float) $r->last()->actual_numeric)
            : collect();

        $n = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2), '0'), '.');

        return [
            'title' => 'Indicator performance',
            'kind' => 'table',
            'note' => 'Actual = latest verified result. Achievement = latest actual ÷ latest target.',
            'columns' => ['Level', 'Indicator', 'Unit', 'Baseline', 'Target', 'Actual (period)', 'Actual (latest)', 'Achievement'],
            'rows' => $progress->sortBy(fn ($i) => ['impact' => 0, 'outcome' => 1, 'output' => 2, 'activity' => 3][$i['level']] ?? 9)
                ->map(fn ($i) => [
                    ucfirst((string) $i['level']),
                    trim(($i['code'] ? $i['code'].' · ' : '').$i['name']),
                    $i['unit'] ?: '—',
                    $n($i['baseline']),
                    $n($i['target']).($i['target_period'] ? ' ('.$i['target_period'].')' : ''),
                    $n($inPeriod[$i['id']] ?? null),
                    $n($i['actual']),
                    $this->pct($i['percent']),
                ])->values()->all(),
        ];
    }

    private function sectionProgrammes(Carbon $start, Carbon $end): array
    {
        $activities = $this->has('activities')
            ? DB::table('activities')->whereNotNull('project_id')
                ->selectRaw("project_id, sum(case when status = 'completed' and updated_at between ? and ? then 1 else 0 end) as done_in_period", [$start->toDateTimeString(), $end->toDateTimeString()])
                ->groupBy('project_id')->pluck('done_in_period', 'project_id')
            : collect();

        $rows = [];
        foreach ($this->meal->programmes() as $p) {
            $rows[] = ['Programme', $p['name'], ucfirst((string) $p['status']), $this->pct($p['progress']), $p['enrolled'], $p['completed'], $p['targets_achieved'].' / '.$p['targets'], '—'];
        }
        foreach ($this->meal->projects() as $p) {
            $rows[] = ['Project', $p['name'].($p['programme'] ? ' ('.$p['programme'].')' : ''), ucfirst((string) $p['status']), $this->pct($p['progress']), $p['enrolled'], $p['completed'],
                $p['activities_done'].' / '.$p['activities'].' activities', (int) ($activities[$p['id']] ?? 0)];
        }

        return [
            'title' => 'Programmes and projects',
            'kind' => 'table',
            'columns' => ['Type', 'Name', 'Status', 'Progress', 'Enrolled', 'Completed', 'Targets / activities', 'Activities completed in period'],
            'rows' => $rows,
        ];
    }

    /** Mentorship, events and jobs in the period. */
    private function sectionEngagement(Carbon $start, Carbon $end): array
    {
        $eventIds = $this->has('events') ? DB::table('events')->whereBetween('starts_at', [$start, $end])->pluck('id') : collect();

        return [
            'title' => 'Mentorship, events and jobs',
            'kind' => 'cards',
            'cards' => [
                ['New mentorship matches', $this->count('mentor_matches', fn ($q) => $q->whereBetween('created_at', [$start, $end])), null],
                ['Mentorship sessions held', $this->count('mentorship_sessions', fn ($q) => $q->where('status', 'completed')->whereBetween('scheduled_at', [$start, $end])), null],
                ['Events held', $eventIds->count(), null],
                ['Event registrations', $eventIds->isEmpty() ? 0 : $this->count('event_registrations', fn ($q) => $q->whereIn('event_id', $eventIds)), null],
                ['Event attendance', $eventIds->isEmpty() ? 0 : $this->count('event_attendance_records', fn ($q) => $q->whereIn('event_id', $eventIds)->whereIn('attendance_status', self::ATTENDED_EVENT)), null],
                ['Job applications', $this->count('job_applications', fn ($q) => $q->whereBetween('created_at', [$start, $end])), null],
                ['Placements (hired)', $this->count('job_applications', fn ($q) => $q->where('status', 'hired')->whereBetween('updated_at', [$start, $end])), null],
            ],
        ];
    }

    private function sectionSurveys(Carbon $start, Carbon $end): array
    {
        if (! $this->has('survey_responses')) {
            return ['title' => 'Surveys', 'kind' => 'cards', 'cards' => []];
        }

        $rows = DB::table('survey_responses')->join('surveys', 'surveys.id', '=', 'survey_responses.survey_id')
            ->where('survey_responses.status', 'submitted')
            ->whereBetween(DB::raw('coalesce(survey_responses.submitted_at, survey_responses.created_at)'), [$start, $end])
            ->select('surveys.title', 'surveys.is_scored', DB::raw('count(*) as n'), DB::raw('avg(survey_responses.percentage) as score'))
            ->groupBy('surveys.id', 'surveys.title', 'surveys.is_scored')->orderByDesc('n')->get();

        return [
            'title' => 'Surveys',
            'kind' => 'table',
            'note' => number_format($rows->sum('n')).' responses submitted in the period.',
            'columns' => ['Survey', 'Responses', 'Average score'],
            'rows' => $rows->map(fn ($r) => [$r->title, (int) $r->n, $r->is_scored && $r->score !== null ? $this->pct((float) $r->score) : '—'])->values()->all(),
        ];
    }

    private function sectionStories(Carbon $start, Carbon $end): array
    {
        if (! $this->has('success_stories')) {
            return ['title' => 'Success stories', 'kind' => 'stories', 'stories' => []];
        }

        $stories = SuccessStory::reportable()->with(['participant:id,name', 'programme:id,name'])
            ->whereBetween(DB::raw('coalesce(story_date, created_at)'), [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->orderByDesc('story_date')->limit(30)->get();

        return [
            'title' => 'Success stories',
            'kind' => 'stories',
            'note' => 'Approved stories where the participant gave consent. Names are withheld where the participant asked.',
            'stories' => $stories->map(fn (SuccessStory $s) => [
                'title' => $s->title,
                'name' => $s->displayName(),
                'programme' => $s->programme?->name,
                'location' => $s->location,
                'date' => $s->story_date?->format('d M Y'),
                'summary' => $s->summary,
                'before' => $s->before_situation,
                'support' => $s->support_received,
                'change' => $s->change_achieved,
                'quote' => $s->quote,
                'consent' => SuccessStory::CONSENT_SCOPES[$s->consent_scope] ?? $s->consent_scope,
            ])->all(),
        ];
    }

    /**
     * The last complete period of each periodic type that has no report
     * yet, generated and returned. Run daily; safe to run repeatedly.
     *
     * @return list<MealReport>
     */
    public function generateDue(?Carbon $today = null): array
    {
        $today ??= now();
        $made = [];

        foreach (['monthly' => 'subMonthNoOverflow', 'quarterly' => 'subQuarterNoOverflow', 'annual' => 'subYearNoOverflow'] as $type => $back) {
            [$start, $end, $label] = $this->period($type, $today->copy()->{$back}()->toDateString());
            if (MealReport::where('type', $type)->whereDate('period_start', $start->toDateString())->exists()) {
                continue;
            }
            $made[] = $this->generate($type, $start, $end, $label, [], null, true);
        }

        return $made;
    }

    private function between($query, $column, Carbon $start, Carbon $end)
    {
        return $query->whereBetween($column, [$start, $end]);
    }

    private function pct($value): string
    {
        return $value === null ? '—' : rtrim(rtrim(number_format((float) $value, 1), '0'), '.').'%';
    }

    private function has(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (Throwable) {
            return false;
        }
    }

    private function count(string $table, ?callable $scope = null): int
    {
        if (! $this->has($table)) {
            return 0;
        }

        $query = DB::table($table);
        if ($scope) {
            $scope($query);
        }

        return (int) $query->count();
    }
}
