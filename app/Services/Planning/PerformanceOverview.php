<?php

namespace App\Services\Planning;

use App\Models\Activity;
use App\Models\BudgetLine;
use App\Models\Department;
use App\Models\Employee;
use App\Models\FundingOpportunity;
use App\Models\IncomeRecord;
use App\Models\IncomeTarget;
use App\Models\OperationsRecord;
use App\Models\PaymentVoucher;
use App\Models\Risk;
use App\Models\StrategicPlan;
use App\Models\User;
use App\Models\Workplan;
use App\Services\Dashboard\StaffWorkspaceService;
use App\Services\Finance\BudgetBalance;
use App\Services\WeeklyReportService;
use App\Support\FinanceAccess;
use App\Support\FundingAccess;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The organization's performance in one year, from the records people already keep. The Executive Director
 * reads it live; the Board gets a copy saved with the approved quarter, without names of staff.
 *
 *  cards:    [['key', 'label', 'value' => number|null, 'unit', 'detail', 'icon', 'url'?]]
 *  sections: [['title', 'note', 'columns' => [label => false (text) | true (number) | '%' (bar)], 'rows', 'total', 'urls'?]]
 */
final class PerformanceOverview
{
    private const COUNTED = [...Workplan::RUNNING, 'completed'];

    /** Titles in these categories can point at a person, so the Board sees only how many there are. */
    private const PRIVATE_RISKS = ['People & HR', 'Safeguarding'];

    private const LIST = 15;

    public function __construct(private PlanningProgressService $progress, private BudgetBalance $balance, private WeeklyReportService $weekly) {}

    /** For the Board: figures of the year up to the end of the quarter. Nothing here names or links to a member of staff. */
    public function board(int $year, CarbonInterface $to): array
    {
        $plan = $this->plan($year);
        [$goals, $outcomes] = [$this->goals($plan, $year), $this->outcomes($plan, $year)];

        return [
            'cards' => array_values(array_filter([...$this->strategyCards($goals, $outcomes), ...$this->moneyCards($year, $to), $this->riskCard()])),
            'sections' => array_values(array_filter([
                $this->goalSection($plan, $goals), $this->outcomeSection($outcomes), $this->planSection($year, false),
                $this->financeSection($year, $to), $this->sustainabilitySection($year, $to), $this->fundraisingSection($year, $to), $this->boardRisks(),
            ])),
        ];
    }

    /** For the Executive Director and whoever keeps the plans. Money only for people who may see it. */
    public function executive(User $user, int $year): array
    {
        $to = CarbonImmutable::create($year)->endOfYear()->min(CarbonImmutable::now());
        $plan = $this->plan($year);
        [$goals, $outcomes] = [$this->goals($plan, $year), $this->outcomes($plan, $year)];
        [$money, $funding] = [FinanceAccess::canView($user), FundingAccess::sees($user)];
        $late = $this->lateDeliverables();
        $actions = OperationsRecord::where('kind', 'action')->overdue();

        return [
            'cards' => array_values(array_filter([
                ...$this->strategyCards($goals, $outcomes, ['plan' => $plan?->id, 'year' => $year]),
                $this->card('late', 'Deliverables overdue', (clone $late)->count(), '', 'in approved work plans', 'fa-list-check', route('admin.planning.workplans.index')),
                $this->card('actions', 'Management actions overdue', (clone $actions)->count(), '', 'past their due date', 'fa-clipboard-list', route('admin.planning.actions.index', ['status' => 'overdue'])),
                ...($funding ? $this->moneyCards($year, $to, true) : []),
                ['url' => route('admin.risks.index', ['level' => 'high'])] + $this->riskCard(),
            ])),
            'sections' => array_values(array_filter([
                $this->goalSection($plan, $goals, true), $this->outcomeSection($outcomes), $this->planSection($year, true),
                $this->lateSection($late), $this->actionSection($actions),
                $money ? $this->financeSection($year, $to) : null,
                $funding ? $this->sustainabilitySection($year, $to) : null,
                $funding ? $this->fundraisingSection($year, $to) : null,
                $funding ? $this->deadlineSection() : null,
                $this->riskSection(),
            ])),
        ];
    }

    /** What waits for this person, then what has gone wrong in the organization. @return list<array{label:string,value:int,url:?string,tone:string}> */
    public function attention(User $user, int $year): array
    {
        $mine = array_map(fn ($i) => ['label' => $i['label'], 'value' => $i['value'], 'url' => $i['url'], 'tone' => $i['tone']], app(StaffWorkspaceService::class)->myWork($user));
        $item = fn (string $label, int $value, ?string $url, string $tone = 'warning') => compact('label', 'value', 'url', 'tone');
        $week = PlanningWorkItems::lastWeek();
        $missing = PlanningWorkItems::inUse($week) ? $this->weekly->statusList($this->staffIds(), $week)->where('state', 'overdue')->count() : 0;
        $all = [
            $item('High risks still active', Risk::active()->ofLevel('high')->count(), route('admin.risks.index', ['level' => 'high']), 'danger'),
            $item('Risk reviews due', Risk::reviewDue()->count(), route('admin.risks.index', ['status' => 'due'])),
            $item('Deliverables overdue', $this->lateDeliverables()->count(), route('admin.planning.workplans.index'), 'danger'),
            $item('Management actions overdue', OperationsRecord::where('kind', 'action')->overdue()->count(), route('admin.planning.actions.index', ['status' => 'overdue']), 'danger'),
            $item("Departments without an approved {$year} work plan", $this->departmentsWithoutPlan($year), route('admin.planning.workplans.index')),
            $item('Weekly reports missing for last week', $missing, null),
        ];
        if (FundingAccess::sees($user)) {
            $all[] = $item('Funding deadlines within 14 days', FundingOpportunity::deadlineWithin(14)->count(), route('admin.planning.funding.index', ['stage' => 'due']));
            $all[] = $item('Expected income overdue', IncomeRecord::overdue()->count(), route('admin.planning.income.index', ['status' => 'overdue']), 'danger');
            $all[] = $item('Awards without payment dates', FundingOpportunity::unscheduled()->count(), route('admin.planning.funding.index', ['stage' => 'unscheduled']));
        }
        if (FinanceAccess::canView($user)) {
            $all[] = $item('Budget lines overspent or overcommitted', collect($this->balance->lines(BudgetLine::get(['id', 'amount'])))->where('available', '<', 0)->count(), route('admin.finance.reports.budget-vs-actual'), 'danger');
        }
        $labels = array_column($mine, 'label');

        return array_values(array_filter([...$mine, ...$all], fn ($i, $key) => $i['value'] > 0 && ($key < count($mine) || ! in_array($i['label'], $labels, true)), ARRAY_FILTER_USE_BOTH));
    }

    /** The same figures for App\Support\ReportFile. */
    public static function report(array $overview, array $before = [], ?string $note = null): array
    {
        return ['stats' => collect($overview['cards'])->mapWithKeys(fn ($c) => [$c['label'] => self::show($c)])->all(), 'sections' => [...$before, ...$overview['sections']], 'note' => $note, 'signatures' => false];
    }

    public static function show(array $card): string
    {
        return match (true) {
            $card['value'] === null => 'No data',
            $card['unit'] === '%' => rtrim(rtrim(number_format((float) $card['value'], 1), '0'), '.').'%',
            $card['unit'] === '' => number_format((float) $card['value']),
            default => $card['unit'].' '.FinanceAccess::compact($card['value']),
        };
    }

    /** This year, or the first planned year when nothing is planned for this one. */
    public static function defaultYear(): int
    {
        $planned = self::plannedYears();

        return $planned->contains(now()->year) ? now()->year : (int) ($planned->filter(fn ($y) => $y > now()->year)->min() ?? now()->year);
    }

    /** Years there is something to show for, newest first. */
    public static function years(): array
    {
        return self::plannedYears()->push(now()->year)->unique()->sortDesc()->values()->all();
    }

    private static function plannedYears(): Collection
    {
        return StrategicPlan::whereIn('status', ['active', 'closed'])->get()->flatMap(fn ($p) => $p->years())
            ->merge(Workplan::whereIn('level', ['organization', 'department'])->pluck('financial_year')->map(fn ($y) => (int) $y))->filter(fn ($y) => $y >= 2020)->unique()->values();
    }

    private function card(string $key, string $label, float|int|null $value, string $unit, string $detail, string $icon, ?string $url = null): array
    {
        return compact('key', 'label', 'value', 'unit', 'detail', 'icon') + ($url ? ['url' => $url] : []);
    }

    private function section(string $title, array $columns, array $rows, ?string $note = null, ?array $urls = null): array
    {
        return compact('title', 'note', 'columns', 'rows') + ['total' => null] + ($urls ? ['urls' => $urls] : []);
    }

    /* ------------------------------------------------------------ strategy and plans */

    private function plan(int $year): ?StrategicPlan
    {
        return StrategicPlan::whereIn('status', ['active', 'closed'])->where('start_year', '<=', $year)->where('end_year', '>=', $year)
            ->with(['goals.objectives.indicators.targets', 'goals.objectives.indicators.results', 'goals.objectives.deliverables.workplan'])->orderBy('status')->orderByDesc('id')->first();
    }

    private function goals(?StrategicPlan $plan, int $year): Collection
    {
        return collect($plan?->goals)->map(function ($goal) use ($year) {
            $progress = $goal->objectives->map(fn ($o) => $this->progress->objectiveProgress($o, $year));
            $known = $progress->filter(fn ($p) => $p !== null);

            return ['title' => trim(($goal->code ? $goal->code.' ' : '').$goal->title), 'objectives' => $progress->count(), 'started' => $known->filter(fn ($p) => $p > 0)->count(), 'known' => $known,
                'progress' => $known->isEmpty() ? null : round((float) $known->avg(), 1)];
        });
    }

    private function outcomes(?StrategicPlan $plan, int $year): Collection
    {
        return collect($plan?->goals)->flatMap->objectives->flatMap(fn ($o) => $o->indicators->map(fn ($i) => ['indicator' => $i, 'objective' => $o] + $this->progress->indicator($i, $year)))
            ->filter(fn ($r) => $r['target'] || $r['actual'] !== null)->values();
    }

    private function strategyCards(Collection $goals, Collection $outcomes, ?array $query = null): array
    {
        $known = $goals->flatMap(fn ($g) => $g['known']);
        $measured = $outcomes->filter(fn ($o) => $o['percent'] !== null);
        $url = $query ? route('admin.planning.strategy.index', array_filter($query)) : null;

        return [
            $this->card('strategy', 'Strategic plan progress', $known->isEmpty() ? null : round((float) $known->avg(), 1), '%', $goals->sum('started').' of '.$goals->sum('objectives').' objectives started', 'fa-compass', $url),
            $this->card('outcomes', 'Outcome targets met', $measured->isEmpty() ? null : $measured->where('percent', '>=', 100)->count(), '', 'of '.$outcomes->filter(fn ($o) => $o['target'])->count().' with a target this year', 'fa-bullseye', $url),
        ];
    }

    private function goalSection(?StrategicPlan $plan, Collection $goals, bool $links = false): array
    {
        $url = $links && $plan ? route('admin.planning.strategy.index', ['plan' => $plan->id]) : null;

        return $this->section('Strategic plan', ['Goal' => false, 'Objectives' => true, 'Started' => true, 'Progress' => '%'], $goals->map(fn ($g) => [$g['title'], $g['objectives'], $g['started'], $g['progress']])->values()->all(),
            $plan ? $plan->title.'. Progress comes from the organizational work plan.' : 'No approved strategic plan covers this year.', $url ? array_fill(0, $goals->count(), $url) : null);
    }

    private function outcomeSection(Collection $outcomes): array
    {
        return $this->section('Outcomes', ['Indicator' => false, 'Unit' => false, 'Target' => true, 'Verified result' => true, 'Achieved' => '%'],
            $outcomes->map(fn ($o) => [$o['indicator']->name, (string) $o['indicator']->unit_of_measure, $o['target']?->target_numeric === null ? '-' : (float) $o['target']->target_numeric, $o['actual'] ?? '-', $o['percent']])->all(), 'Only results verified by MEAL are counted.');
    }

    private function lateDeliverables()
    {
        return Activity::whereNotIn('status', ['completed', 'cancelled'])->whereDate('end_date', '<', today())->whereHas('workplan', fn ($q) => $q->whereIn('level', ['organization', 'department'])->whereIn('status', Workplan::RUNNING));
    }

    private function planSection(int $year, bool $departments): array
    {
        $plans = Workplan::with(['activities' => fn ($q) => $q->where('status', '!=', 'cancelled')])->where('financial_year', (string) $year)->whereIn('level', $departments ? ['organization', 'department'] : ['organization'])
            ->when(! $departments, fn ($q) => $q->whereIn('status', self::COUNTED))->latest('id')->get();
        $row = function (string $name, ?Workplan $plan) {
            $work = in_array($plan?->status, self::COUNTED, true) ? $plan->activities : collect();

            return [$name, $plan ? ucfirst(str_replace('_', ' ', $plan->status)) : 'No plan yet', $work->count(), $work->where('status', 'completed')->count(),
                $work->filter(fn ($a) => $a->status !== 'completed' && $a->end_date?->lt(today()))->count(), $work->isEmpty() ? null : round((float) $work->avg(fn ($a) => (float) $a->progress_percent), 1)];
        };
        $columns = ['Work plan' => false, 'Status' => false, 'Deliverables' => true, 'Completed' => true, 'Overdue' => true, 'Progress' => '%'];
        $best = fn ($group) => $group->first(fn ($p) => in_array($p->status, self::COUNTED, true)) ?? $group->first();
        $organization = $best($plans->where('level', 'organization'));
        $rows = $organization || $departments ? [$row('Organizational work plan', $organization)] : [];
        if (! $departments) {
            return $this->section('Organizational work plan', $columns, $rows, $rows ? null : 'No approved organizational work plan for this year.');
        }

        $urls = [$organization ? route('admin.planning.workplans.show', $organization) : null];
        $week = PlanningWorkItems::lastWeek();
        $weekly = PlanningWorkItems::inUse($week) ? $this->weekly->statusList($this->staffIds(), $week)->where('state', '!=', 'leave')->groupBy(fn ($r) => (int) $r['employee']->department_id) : null;
        if ($weekly) {
            $columns['Weekly reports in'] = false;
            $rows[0][] = '-';
        }
        foreach (Department::query()->active()->orderBy('name')->get(['id', 'name']) as $department) {
            $plan = $best($plans->where('level', 'department')->where('department_id', $department->id));
            $line = $row($department->name, $plan);
            if ($weekly) {
                $people = $weekly->get($department->id, collect());
                $line[] = $people->isEmpty() ? '-' : $people->whereIn('state', ['submitted', 'accepted'])->count().' of '.$people->count();
            }
            $rows[] = $line;
            $urls[] = $plan ? route('admin.planning.workplans.show', $plan) : null;
        }

        return $this->section('Departments', $columns, $rows, $weekly ? 'Weekly reports are for the week of '.$week->format('d M Y').'.' : null, $urls);
    }

    private function departmentsWithoutPlan(int $year): int
    {
        return Department::query()->active()->whereNotNull('head_user_id')->whereNotIn('id', Workplan::where('level', 'department')->where('financial_year', (string) $year)->whereIn('status', self::COUNTED)->whereNotNull('department_id')->select('department_id'))->count();
    }

    private function lateSection($query): ?array
    {
        $rows = (clone $query)->with(['responsible:id,name', 'workplan.department:id,name'])->orderBy('end_date')->limit(self::LIST)->get();

        return $rows->isEmpty() ? null : $this->section('Overdue deliverables', ['Deliverable' => false, 'Department' => false, 'Responsible' => false, 'Due' => false, 'Progress' => '%'],
            $rows->map(fn ($a) => [$a->label(), $a->workplan->department?->name ?? 'Organization', $a->responsible?->name ?? 'Not assigned', $a->end_date->format('d M Y'), (float) $a->progress_percent])->all(),
            'Oldest first, up to '.self::LIST.'.', $rows->map(fn ($a) => route('admin.planning.workplans.show', $a->workplan))->all());
    }

    private function actionSection($query): ?array
    {
        $rows = (clone $query)->with('owner:id,name')->orderBy('due_date')->limit(self::LIST)->get();

        return $rows->isEmpty() ? null : $this->section('Overdue management actions', ['Action' => false, 'Reference' => false, 'Owner' => false, 'Due' => false],
            $rows->map(fn ($r) => [$r->title, $r->reference, $r->owner?->name ?? 'Not assigned', $r->due_date->format('d M Y')])->all(), 'Oldest first, up to '.self::LIST.'.', $rows->map(fn ($r) => route('admin.operations.records.show', $r))->all());
    }

    private function staffIds(): Collection
    {
        return Employee::whereNotNull('user_id')->pluck('user_id');
    }

    /* ------------------------------------------------------------ money: one row per currency, never added together */

    private function received(int $year, CarbonInterface $to): Collection
    {
        return FundingAccess::ready() ? IncomeRecord::where('status', 'received')->whereDate('received_on', '>=', "{$year}-01-01")->whereDate('received_on', '<=', $to->toDateString())->get() : collect();
    }

    private function moneyCards(int $year, CarbonInterface $to, bool $links = false): array
    {
        if (! FundingAccess::ready()) {
            return [];
        }
        $received = $this->received($year, $to)->groupBy('currency')->map(fn ($r) => (float) $r->sum('received_amount'));
        $open = FundingOpportunity::open()->get(['amount', 'currency'])->groupBy('currency')->map(fn ($r) => (float) $r->sum('amount'));
        $target = IncomeTarget::where('year', $year)->pluck('amount', 'currency');
        $pick = fn (Collection $sums) => $sums->has('UGX') ? 'UGX' : ($sums->keys()->first() ?? 'UGX');
        $others = fn (Collection $sums, string $main) => $sums->except($main)->map(fn ($v, $c) => 'also '.$c.' '.FinanceAccess::compact($v))->join(', ');
        [$in, $pipe] = [$pick($received), $pick($open)];
        $share = (float) ($target[$in] ?? 0) > 0 ? round(($received[$in] ?? 0) / (float) $target[$in] * 100).'% of the year\'s target' : 'no target set';

        return [
            $this->card('income', 'Income received', $received[$in] ?? 0, $in, implode(', ', array_filter([$share, $others($received, $in)])), 'fa-coins', $links ? route('admin.planning.income.index', ['year' => $year]) : null),
            $this->card('pipeline', 'Funding requests open', $open[$pipe] ?? 0, $pipe, $others($open, $pipe) ?: 'amount asked', 'fa-seedling', $links ? route('admin.planning.funding.index') : null),
        ];
    }

    private function financeSection(int $year, CarbonInterface $to): array
    {
        $ready = FundingAccess::ready();
        $received = $this->received($year, $to)->groupBy('currency')->map(fn ($r) => (float) $r->sum('received_amount'));
        $expected = $ready ? IncomeRecord::where('status', 'expected')->whereYear('expected_on', $year)->groupBy('currency')->selectRaw('currency, sum(amount) as total')->pluck('total', 'currency') : collect();
        $targets = $ready ? IncomeTarget::where('year', $year)->pluck('amount', 'currency') : collect();
        $paid = PaymentVoucher::where('status', 'paid')->whereDate('paid_at', '>=', "{$year}-01-01")->whereDate('paid_at', '<=', $to->toDateString())->groupBy('currency')->selectRaw('currency, sum(amount) as total')->pluck('total', 'currency');
        $lines = BudgetLine::whereHas('activity', fn ($q) => $q->where('status', '!=', 'cancelled')->whereDate('start_date', '<=', "{$year}-12-31")->whereDate('end_date', '>=', "{$year}-01-01"))->get(['id', 'amount', 'currency']);
        $budget = collect($this->balance->lines($lines))->groupBy(fn ($p, $id) => $lines->firstWhere('id', $id)->currency);
        $currencies = $received->keys()->merge($expected->keys())->merge($targets->keys())->merge($paid->keys())->merge($budget->keys())->unique()->sort()->values();

        return $this->section('Income and spending', ['Currency' => false, 'Income target' => true, 'Income received' => true, 'Still expected' => true, 'Paid out' => true, 'Received less paid out' => true, 'Budget' => true, 'Budget used' => '%'],
            $currencies->map(function ($c) use ($received, $expected, $targets, $paid, $budget) {
                [$in, $out, $group] = [(float) ($received[$c] ?? 0), (float) ($paid[$c] ?? 0), $budget->get($c, collect())];
                $total = (float) $group->sum('budget');

                return [$c, isset($targets[$c]) ? (float) $targets[$c] : '-', $in, (float) ($expected[$c] ?? 0), $out, round($in - $out, 2), $total ?: '-', $total > 0 ? round(($group->sum('spent') + $group->sum('committed')) / $total * 100, 1) : null];
            })->all(), ($to->year < $year ? 'The year has not started.' : 'January to '.$to->format('F Y').'.').' Budget covers activities running in the year; used is spent and committed.');
    }

    private function sustainabilitySection(int $year, CarbonInterface $to): ?array
    {
        $rows = $this->received($year, $to)->groupBy('currency')->sortKeys()->map(function ($group, $currency) {
            $total = (float) $group->sum('received_amount');
            $largest = (float) $group->groupBy(fn ($r) => mb_strtolower($r->funder))->map(fn ($r) => (float) $r->sum('received_amount'))->max();

            return [$currency, $group->unique(fn ($r) => mb_strtolower($r->funder))->count(), round($largest / $total * 100, 1), round((float) $group->where('restricted', false)->sum('received_amount') / $total * 100, 1)];
        })->values()->all();

        return $rows ? $this->section('Financial sustainability', ['Currency' => false, 'Funders who paid' => true, 'From the largest funder' => '%', 'Unrestricted income' => '%'], $rows, 'A high share from one funder is a risk. Unrestricted income can be used for any purpose.') : null;
    }

    private function fundraisingSection(int $year, CarbonInterface $to): ?array
    {
        if (! FundingAccess::ready()) {
            return null;
        }
        $rows = FundingOpportunity::open()->orWhere(fn ($q) => $q->whereIn('stage', ['won', 'lost'])->whereDate('closed_on', '>=', "{$year}-01-01")->whereDate('closed_on', '<=', $to->toDateString()))->get();

        return $this->section('Fundraising', ['Currency' => false, 'Open requests' => true, 'Amount asked' => true, 'Likely' => true, 'Won this year' => true, 'Amount won' => true, 'Success rate' => '%'],
            $rows->groupBy('currency')->sortKeys()->map(function ($group, $currency) {
                [$open, $won, $lost] = [$group->filter(fn ($o) => $o->isOpen()), $group->where('stage', 'won'), $group->where('stage', 'lost')];
                $decided = $won->count() + $lost->count();

                return [$currency, $open->count(), (float) $open->sum('amount'), round((float) $open->sum(fn ($o) => $o->amount * (int) $o->likelihood / 100), 2), $won->count(), (float) $won->sum('awarded_amount'), $decided ? round($won->count() / $decided * 100, 1) : null];
            })->values()->all(), 'Likely is the amount asked times the likelihood. Success rate is won out of all decisions this year.');
    }

    private function deadlineSection(): ?array
    {
        $rows = FundingOpportunity::deadlineWithin(60)->with('owner:id,name')->orderBy('deadline')->limit(self::LIST)->get();

        return $rows->isEmpty() ? null : $this->section('Next funding deadlines', ['Opportunity' => false, 'Funder' => false, 'Amount' => false, 'Deadline' => false, 'Led by' => false],
            $rows->map(fn ($o) => [$o->title, $o->funder, $o->currency.' '.number_format((float) $o->amount), $o->deadline->format('d M Y'), $o->owner?->name ?? 'Not assigned'])->all(), null, $rows->map(fn ($o) => route('admin.planning.funding.index', ['search' => $o->title]))->all());
    }

    /* ------------------------------------------------------------ risks */

    private function riskCard(): array
    {
        return $this->card('risks', 'High risks', Risk::active()->ofLevel('high')->count(), '', 'of '.Risk::active()->count().' active risks', 'fa-triangle-exclamation');
    }

    private function riskSection(): array
    {
        $rows = Risk::active()->ofLevel('high')->with('owner:id,name')->mostSerious()->limit(self::LIST)->get();

        return $this->section('Major risks', ['Risk' => false, 'Category' => false, 'Score' => true, 'Owner' => false, 'Review by' => false], $rows->map(fn ($r) => [$r->title, $r->category, $r->score(), $r->owner?->name ?? 'No owner', $r->review_date->format('d M Y')])->all(),
            $rows->isEmpty() ? 'No high risks are active.' : null, $rows->map(fn ($r) => route('admin.risks.index', ['search' => $r->reference]))->all());
    }

    private function boardRisks(): array
    {
        [$private, $open] = Risk::active()->ofLevel('high')->mostSerious()->get()->partition(fn ($r) => in_array($r->category, self::PRIVATE_RISKS, true));
        $rows = $open->map(fn ($r) => [$r->title, $r->category, $r->score(), Risk::STATUSES[$r->status] ?? $r->status])
            ->concat($private->groupBy('category')->map(fn ($g, $category) => [$g->count().' '.($g->count() === 1 ? 'risk' : 'risks').', details kept by management', $category, $g->max(fn ($r) => $r->score()), '-']));

        return $this->section('Major risks', ['Risk' => false, 'Category' => false, 'Score' => true, 'Status' => false], $rows->values()->all(), $rows->isEmpty() ? 'No high risks are active.' : 'Score is how likely (1 to 5) times how serious (1 to 5). High is 12 or more.');
    }
}
