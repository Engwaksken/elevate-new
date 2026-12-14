<?php

namespace App\Services\Meal;

use App\Models\Indicator;
use App\Models\IndicatorResult;
use App\Models\Programme;
use App\Models\Project;
use App\Models\Result;
use App\Models\ResultsFramework;
use App\Models\Survey;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Figures for the MEAL dashboard: overall impact, programmes, projects,
 * reports, surveys, the frameworks in use and the results hierarchy with
 * indicator progress (latest verified actual against the latest target).
 */
class MealDashboardService
{
    /** Indicator progress for every indicator, keyed by id (computed once per request). */
    private ?Collection $progress = null;

    public function overview(): array
    {
        $enrolments = $this->table('enrolments');
        $total = $enrolments ? (int) DB::table('enrolments')->count() : 0;
        $completed = $enrolments ? (int) DB::table('enrolments')->where('status', 'completed')->count() : 0;
        $dropped = $enrolments ? (int) DB::table('enrolments')->whereIn('status', LearningDashboardService::DROPPED)->count() : 0;

        $indicators = $this->indicatorProgress();
        $withTarget = $indicators->filter(fn ($i) => $i['percent'] !== null);

        $outcomes = $this->table('participant_outcomes')
            ? DB::table('participant_outcomes')->where('verification_status', 'verified')
                ->select('outcome_type', DB::raw('count(*) as total'))->groupBy('outcome_type')->pluck('total', 'outcome_type')
            : collect();

        return [
            'participants' => $this->count('users', fn ($q) => $q->where('user_type', 'participant')),
            'enrolments' => $total,
            'completed' => $completed,
            'completion_rate' => $total ? round($completed / $total * 100, 1) : null,
            'dropout_rate' => $total ? round($dropped / $total * 100, 1) : null,
            'certificates' => $this->count('certificates'),
            'verified_outcomes' => (int) $outcomes->sum(),
            'outcomes_by_type' => $outcomes->mapWithKeys(fn ($n, $type) => [ucfirst(str_replace('_', ' ', (string) $type)) => (int) $n])->all(),
            'active_mentorships' => $this->count('mentor_matches', fn ($q) => $q->where('status', 'active')),
            'programmes_active' => $this->count('programmes', fn ($q) => $q->where('status', 'active')),
            'projects_active' => $this->count('projects', fn ($q) => $q->where('status', 'active')),
            'indicators' => $indicators->count(),
            'indicators_on_track' => $withTarget->where('percent', '>=', 75)->count(),
            'indicators_behind' => $withTarget->where('percent', '<', 75)->count(),
            'indicators_no_data' => $indicators->count() - $withTarget->count(),
            'survey_responses' => $this->count('survey_responses', fn ($q) => $q->where('status', 'submitted')),
            'impact' => $indicators->where('level', 'impact')->values()->all(),
            'outcome' => $indicators->where('level', 'outcome')->values()->take(12)->all(),
        ];
    }

    public function programmes(): Collection
    {
        if (! $this->table('programmes')) {
            return collect();
        }

        $enrolled = $this->enrolmentsBy('programme_id');
        $indicators = $this->indicatorProgress();

        return Programme::withCount(['projects', 'cohorts'])->with('targets')->orderByRaw("status = 'active' desc")->orderBy('name')->get()
            ->map(fn (Programme $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'code' => $p->code,
                'status' => $p->status,
                'start_date' => $p->start_date,
                'end_date' => $p->end_date,
                'progress' => (float) $p->progress_percent,
                'projects' => $p->projects_count,
                'cohorts' => $p->cohorts_count,
                'enrolled' => $enrolled[$p->id]['total'] ?? 0,
                'completed' => $enrolled[$p->id]['completed'] ?? 0,
                'dropped' => $enrolled[$p->id]['dropped'] ?? 0,
                'targets' => $p->targets->count(),
                'targets_achieved' => $p->targets->filter(fn ($t) => (float) $t->progress_percent >= 100 || $t->status === 'achieved')->count(),
                'indicators' => $indicators->where('programme_id', $p->id)->count(),
            ]);
    }

    public function projects(): Collection
    {
        if (! $this->table('projects')) {
            return collect();
        }

        $enrolled = $this->enrolmentsBy('project_id');
        $indicators = $this->indicatorProgress();
        $activities = $this->table('activities')
            ? DB::table('activities')->whereNotNull('project_id')
                ->select('project_id', DB::raw('count(*) as total'), DB::raw("sum(case when status = 'completed' then 1 else 0 end) as done"), DB::raw('avg(progress_percent) as progress'))
                ->groupBy('project_id')->get()->keyBy('project_id')
            : collect();

        return Project::with('programme:id,name')->orderByRaw("status = 'active' desc")->orderBy('name')->get()
            ->map(function (Project $p) use ($enrolled, $indicators, $activities) {
                $a = $activities[$p->id] ?? null;
                $projectIndicators = $indicators->where('project_id', $p->id);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'code' => $p->code,
                    'programme' => $p->programme?->name,
                    'status' => $p->status,
                    'start_date' => $p->start_date,
                    'end_date' => $p->end_date,
                    'activities' => (int) ($a->total ?? 0),
                    'activities_done' => (int) ($a->done ?? 0),
                    'progress' => $a ? round((float) $a->progress, 1) : null,
                    'enrolled' => $enrolled[$p->id]['total'] ?? 0,
                    'completed' => $enrolled[$p->id]['completed'] ?? 0,
                    'indicators' => $projectIndicators->count(),
                    'indicators_on_track' => $projectIndicators->where('percent', '>=', 75)->count(),
                ];
            });
    }

    public function reports(): array
    {
        return [
            'pending_results' => $this->table('indicator_results')
                ? IndicatorResult::with('indicator:id,name,code')->where('verification_status', 'submitted')->latest()->limit(10)->get()
                : collect(),
            'recent_verified' => $this->table('indicator_results')
                ? IndicatorResult::with('indicator:id,name,code,unit_of_measure')->where('verification_status', 'verified')->latest('verified_at')->limit(10)->get()
                : collect(),
            'pending_outcomes' => $this->count('participant_outcomes', fn ($q) => $q->where('verification_status', 'submitted')),
            'counts' => [
                'pending_results' => $this->count('indicator_results', fn ($q) => $q->where('verification_status', 'submitted')),
                'verified_results' => $this->count('indicator_results', fn ($q) => $q->where('verification_status', 'verified')),
                'workplans' => $this->count('workplans'),
                'attendance_sessions' => $this->count('attendance_sessions'),
            ],
        ];
    }

    public function surveys(): Collection
    {
        if (! $this->table('surveys')) {
            return collect();
        }

        return Survey::withCount([
            'responses as submitted_count' => fn ($q) => $q->where('status', 'submitted'),
            'responses as draft_count' => fn ($q) => $q->where('status', '!=', 'submitted'),
            'questions',
        ])->withAvg(['responses as average_score' => fn ($q) => $q->where('status', 'submitted')], 'percentage')
            ->latest()->limit(50)->get()
            ->map(fn (Survey $s) => [
                'id' => $s->id,
                'title' => $s->title,
                'status' => $s->status,
                'access' => $s->access_type,
                'questions' => $s->questions_count,
                'submitted' => $s->submitted_count,
                'drafts' => $s->draft_count,
                'average_score' => $s->is_scored && $s->average_score !== null ? round((float) $s->average_score, 1) : null,
                'opens_at' => $s->opens_at,
                'closes_at' => $s->closes_at,
            ]);
    }

    /** The frameworks in use, with how many results sit at each level. */
    public function frameworks(): Collection
    {
        if (! $this->table('results_frameworks')) {
            return collect();
        }

        $indicators = $this->indicatorProgress();
        $programmes = Programme::pluck('name', 'id');
        $projects = Project::pluck('name', 'id');

        return ResultsFramework::with('results:id,results_framework_id,result_level')->orderBy('title')->get()
            ->map(function (ResultsFramework $f) use ($indicators, $programmes, $projects) {
                $resultIds = $f->results->pluck('id');
                $linked = $indicators->whereIn('result_id', $resultIds);

                return [
                    'id' => $f->id,
                    'title' => $f->title,
                    'description' => $f->description,
                    'programme' => $programmes[$f->programme_id] ?? null,
                    'project' => $projects[$f->project_id] ?? null,
                    'levels' => collect(['impact', 'outcome', 'output', 'activity'])
                        ->mapWithKeys(fn ($level) => [$level => $f->results->where('result_level', $level)->count()])->all(),
                    'indicators' => $linked->count(),
                    'on_track' => $linked->where('percent', '>=', 75)->count(),
                    'average' => $linked->whereNotNull('percent')->isEmpty() ? null : round($linked->whereNotNull('percent')->avg('percent'), 1),
                ];
            });
    }

    /**
     * The results hierarchy of each framework (impact → outcome → output →
     * activity), with each result's indicators and their progress.
     */
    public function resultsTree(?int $frameworkId = null): Collection
    {
        if (! $this->table('results_frameworks') || ! $this->table('results')) {
            return collect();
        }

        $indicators = $this->indicatorProgress()->groupBy('result_id');
        $frameworks = ResultsFramework::with('results')->when($frameworkId, fn ($q) => $q->whereKey($frameworkId))->orderBy('title')->get();

        return $frameworks->map(function (ResultsFramework $f) use ($indicators) {
            $order = ['impact' => 0, 'outcome' => 1, 'output' => 2, 'activity' => 3];
            $ids = $f->results->pluck('id')->all();
            // A result whose parent is missing or in another framework is shown at the top.
            $byParent = $f->results->groupBy(fn (Result $r) => $r->parent_id && in_array($r->parent_id, $ids, true) ? (int) $r->parent_id : 0);

            $build = function (int $parentId, int $depth) use (&$build, $byParent, $indicators, $order): array {
                if ($depth > 8) {
                    return [];
                }

                return ($byParent[$parentId] ?? collect())
                    ->sortBy(fn (Result $r) => ($order[$r->result_level] ?? 9).'-'.str_pad((string) $r->id, 10, '0', STR_PAD_LEFT))
                    ->map(fn (Result $r) => [
                        'id' => $r->id,
                        'level' => $r->result_level,
                        'title' => $r->title,
                        'description' => $r->description,
                        'indicators' => ($indicators[$r->id] ?? collect())->values()->all(),
                        'children' => $build($r->id, $depth + 1),
                    ])->values()->all();
            };

            return ['id' => $f->id, 'title' => $f->title, 'description' => $f->description, 'results' => $build(0, 0)];
        });
    }

    /**
     * Each indicator with its latest target and its latest verified actual.
     * percent = actual / target * 100 (null without both).
     */
    public function indicatorProgress(): Collection
    {
        if ($this->progress !== null) {
            return $this->progress;
        }

        if (! $this->table('indicators')) {
            return $this->progress = collect();
        }

        $targets = $this->table('indicator_targets')
            ? DB::table('indicator_targets')->whereNotNull('target_numeric')->orderBy('period_end')->orderBy('id')->get()->groupBy('indicator_id')
            : collect();
        $actuals = $this->table('indicator_results')
            ? DB::table('indicator_results')->where('verification_status', 'verified')->whereNotNull('actual_numeric')
                ->orderBy('verified_at')->orderBy('id')->get()->groupBy('indicator_id')
            : collect();

        return $this->progress = Indicator::orderBy('result_level')->orderBy('name')->get()->map(function (Indicator $i) use ($targets, $actuals) {
            $target = ($targets[$i->id] ?? collect())->last();
            $actual = ($actuals[$i->id] ?? collect())->last();
            $targetValue = $target ? (float) $target->target_numeric : null;
            $actualValue = $actual ? (float) $actual->actual_numeric : null;
            $baseline = $i->baseline_numeric !== null ? (float) $i->baseline_numeric : null;

            return [
                'id' => $i->id,
                'name' => $i->name,
                'code' => $i->code,
                'level' => $i->result_level,
                'unit' => $i->unit_of_measure,
                'programme_id' => $i->programme_id,
                'project_id' => $i->project_id,
                'result_id' => $i->result_id,
                'status' => $i->status,
                'baseline' => $baseline,
                'target' => $targetValue,
                'target_period' => $target->period_label ?? null,
                'actual' => $actualValue,
                'actual_period' => $actual->reporting_period ?? null,
                'percent' => $targetValue && $actualValue !== null ? round(min($actualValue / $targetValue * 100, 999), 1) : null,
            ];
        });
    }

    /** Enrolment totals per programme or project (from the course, else the cohort). */
    private function enrolmentsBy(string $column): array
    {
        if (! $this->table('enrolments') || ! $this->table('courses')) {
            return [];
        }

        try {
            $rows = DB::table('enrolments')
                ->leftJoin('courses', 'courses.id', '=', 'enrolments.course_id')
                ->leftJoin('cohorts', 'cohorts.id', '=', 'enrolments.cohort_id')
                ->selectRaw("coalesce(courses.{$column}, cohorts.{$column}) as owner, enrolments.status, count(*) as total")
                ->groupBy('owner', 'enrolments.status')
                ->get();
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if ($row->owner === null) {
                continue;
            }
            $key = (int) $row->owner;
            $out[$key] ??= ['total' => 0, 'completed' => 0, 'dropped' => 0];
            $out[$key]['total'] += (int) $row->total;
            if ($row->status === 'completed') {
                $out[$key]['completed'] += (int) $row->total;
            }
            if (in_array($row->status, LearningDashboardService::DROPPED, true)) {
                $out[$key]['dropped'] += (int) $row->total;
            }
        }

        return $out;
    }

    private function table(string $name): bool
    {
        try {
            return Schema::hasTable($name);
        } catch (Throwable) {
            return false;
        }
    }

    private function count(string $table, ?callable $scope = null): int
    {
        if (! $this->table($table)) {
            return 0;
        }

        try {
            $query = DB::table($table);
            if ($scope) {
                $scope($query);
            }

            return (int) $query->count();
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
