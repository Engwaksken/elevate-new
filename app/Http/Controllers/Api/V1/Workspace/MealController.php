<?php

namespace App\Http\Controllers\Api\V1\Workspace;

use App\Http\Controllers\Admin\ME\MealReportController;
use App\Http\Controllers\Controller;
use App\Models\CourseCall;
use App\Models\MealReport;
use App\Models\Programme;
use App\Models\SuccessStory;
use App\Services\Meal\LearningDashboardService;
use App\Services\Meal\MealDashboardService;
use App\Services\Meal\MealReportService;
use App\Services\Meal\SuccessStoryService;
use App\Services\NotificationDispatcher;
use App\Support\MealAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** MEAL and learning dashboards, reports and success stories for the mobile app. */
class MealController extends Controller
{
    public function dashboard(Request $request, MealDashboardService $meal)
    {
        abort_unless(MealAccess::canView($request->user()), 403, 'You do not have access to MEAL.');

        $overview = $meal->overview();
        unset($overview['impact'], $overview['outcome']);

        return response()->json([
            'overview' => $overview,
            'indicators' => $meal->indicatorProgress()->map(fn ($i) => collect($i)->only(['id', 'name', 'code', 'level', 'unit', 'baseline', 'target', 'target_period', 'actual', 'actual_period', 'percent']))->values(),
            'programmes' => $meal->programmes()->map(fn ($p) => collect($p)->except(['start_date', 'end_date']))->values(),
            'projects' => $meal->projects()->map(fn ($p) => collect($p)->except(['start_date', 'end_date']))->values(),
            'surveys' => $meal->surveys()->take(20)->map(fn ($s) => collect($s)->except(['opens_at', 'closes_at']))->values(),
            'frameworks' => $meal->frameworks()->values(),
            'can_manage' => MealAccess::canManage($request->user()),
        ]);
    }

    public function learning(Request $request, LearningDashboardService $learning)
    {
        abort_unless(MealAccess::canViewLearning($request->user()), 403, 'You do not have access to the learning dashboard.');

        $filters = $request->validate([
            'course_id' => ['nullable', 'integer'],
            'cohort_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $data = $learning->build($filters);

        return response()->json([
            'summary' => $data['summary'],
            'statuses' => $data['statuses'],
            'courses' => collect($data['courses'])->values(),
            'cohorts' => collect($data['cohorts'])->values(),
            'months' => collect($data['months'])->values(),
            'at_risk' => collect($data['at_risk'])->take(50)->values(),
            'options' => [
                'courses' => DB::table('courses')->orderBy('title')->get(['id', 'title as name']),
                'cohorts' => DB::table('cohorts')->orderBy('name')->get(['id', 'name']),
            ],
        ]);
    }

    public function reports(Request $request)
    {
        abort_unless(MealAccess::canView($request->user()), 403, 'You do not have access to MEAL reports.');

        $page = MealReport::query()
            ->when($request->get('type'), fn ($q, $t) => $q->where('type', $t))
            ->orderByDesc('period_start')->orderByDesc('id')->paginate(30);

        return response()->json([
            'data' => collect($page->items())->map(fn (MealReport $r) => $this->summary($r))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
            'types' => collect(MealReportService::TYPES)->map(fn ($t, $key) => ['key' => $key, 'label' => $t['label'], 'periodic' => $t['periodic'], 'description' => $t['description']])->values(),
            'course_calls' => CourseCall::orderByDesc('opens_at')->limit(100)->get(['id', 'title']),
            'can_manage' => MealAccess::canManage($request->user()),
        ]);
    }

    public function report(Request $request, MealReport $report)
    {
        abort_unless(MealAccess::canView($request->user()), 403, 'You do not have access to MEAL reports.');

        return response()->json($this->summary($report) + [
            'narrative' => collect(MealReport::NARRATIVE)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'text' => $report->narrative[$key] ?? ''])->values(),
            'sections' => $report->data['sections'] ?? [],
            'pdf_path' => HomeController::pathOf(route('admin.meal.reports.pdf', $report)),
            'web_path' => HomeController::pathOf(route('admin.meal.reports.show', $report)),
            'can_approve' => ! $report->isApproved() && MealAccess::canManage($request->user()),
        ]);
    }

    public function generate(Request $request, MealReportService $service)
    {
        abort_unless(MealAccess::canView($request->user()), 403, 'You do not have access to MEAL reports.');

        $data = $request->validate(MealReportController::rules());
        [$start, $end, $label] = $service->period($data['type'], $data['period_date'] ?? null, $data['from'] ?? null, $data['to'] ?? null);
        $report = $service->generate($data['type'], $start, $end, $label, ['course_call_id' => $data['course_call_id'] ?? null], $request->user());

        return response()->json(['message' => 'Report generated.', 'report' => $this->summary($report)], 201);
    }

    public function approve(Request $request, MealReport $report, NotificationDispatcher $notify)
    {
        abort_unless(MealAccess::canManage($request->user()), 403, 'Only MEAL managers can approve reports.');

        if (! $report->isApproved()) {
            $report->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
            if ($report->generator && $report->generated_by !== $request->user()->id) {
                $notify->notify($report->generator, 'meal_report', 'Report approved', $report->title.' was approved.', route('admin.meal.reports.show', $report));
            }
        }

        return response()->json(['message' => 'Report approved.', 'report' => $this->summary($report->fresh())]);
    }

    public function stories(Request $request)
    {
        $user = $request->user();
        $all = MealAccess::canView($user);

        $stories = SuccessStory::with('programme:id,name')
            ->when(! $all, fn ($q) => $q->where('submitted_by', $user->id))
            ->when($request->get('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->limit(100)->get();

        return response()->json([
            'data' => $stories->map(fn (SuccessStory $s) => [
                'id' => $s->id,
                'title' => $s->title,
                'participant' => $s->participant_name,
                'programme' => $s->programme?->name,
                'summary' => $s->summary,
                'change_achieved' => $s->change_achieved,
                'quote' => $s->quote,
                'story_date' => $s->story_date?->toDateString(),
                'consent_obtained' => $s->consent_obtained,
                'status' => $s->status,
                'review_note' => $s->review_note,
                'mine' => $s->submitted_by === $user->id,
            ])->values(),
            'programmes' => Programme::orderBy('name')->get(['id', 'name']),
            'consent_scopes' => collect(SuccessStory::CONSENT_SCOPES)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'can_review' => MealAccess::canManage($user),
        ]);
    }

    public function storeStory(Request $request, SuccessStoryService $stories)
    {
        $story = $stories->submit($request->validate(SuccessStoryService::rules()), $request->user());

        return response()->json(['message' => 'Story submitted for review.', 'id' => $story->id], 201);
    }

    public function reviewStory(Request $request, SuccessStory $story, SuccessStoryService $stories)
    {
        abort_unless(MealAccess::canManage($request->user()), 403, 'Only MEAL managers can review stories.');

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ]);
        if ($error = $stories->review($story, $data['decision'], $data['review_note'] ?? null, $request->user())) {
            return response()->json(['message' => $error], 422);
        }

        return response()->json(['message' => 'Story '.$data['decision'].'.']);
    }

    private function summary(MealReport $r): array
    {
        return [
            'id' => $r->id,
            'type' => $r->type,
            'type_label' => $r->typeLabel(),
            'title' => $r->title,
            'period_label' => $r->period_label,
            'period_start' => $r->period_start?->toDateString(),
            'period_end' => $r->period_end?->toDateString(),
            'status' => $r->status,
            'auto_generated' => $r->auto_generated,
            'generated_at' => $r->generated_at?->toIso8601String(),
        ];
    }
}
