<?php

namespace App\Http\Controllers\Admin\ME;

use App\Http\Controllers\Controller;
use App\Models\CourseCall;
use App\Models\MealReport;
use App\Services\Meal\MealReportService;
use App\Services\NotificationDispatcher;
use App\Support\MealAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** MEAL report centre: generate, read, write the narrative, approve and download reports. */
class MealReportController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(MealAccess::canView($request->user()), 403);

        $reports = MealReport::with('generator:id,name')
            ->when($request->get('type'), fn ($q, $t) => $q->where('type', $t))
            ->when($request->get('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('period_start')->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('admin.me.reports.index', [
            'reports' => $reports,
            'types' => MealReportService::TYPES,
            'calls' => CourseCall::orderByDesc('opens_at')->limit(200)->get(['id', 'title', 'opens_at']),
            'canManage' => MealAccess::canManage($request->user()),
        ]);
    }

    public function store(Request $request, MealReportService $service)
    {
        abort_unless(MealAccess::canView($request->user()), 403);

        $data = $this->validated($request);
        [$start, $end, $label] = $service->period($data['type'], $data['period_date'] ?? null, $data['from'] ?? null, $data['to'] ?? null);

        $report = $service->generate($data['type'], $start, $end, $label, ['course_call_id' => $data['course_call_id'] ?? null], $request->user());

        return redirect()->route('admin.meal.reports.show', $report)->with('success', 'Report generated. Add the narrative, then approve it.');
    }

    public function show(Request $request, MealReport $report)
    {
        abort_unless(MealAccess::canView($request->user()), 403);

        return view('admin.me.reports.show', [
            'report' => $report->load(['generator:id,name', 'approver:id,name']),
            'canManage' => MealAccess::canManage($request->user()),
        ]);
    }

    public function update(Request $request, MealReport $report)
    {
        abort_unless(MealAccess::canView($request->user()), 403);
        abort_if($report->isApproved(), 422, 'An approved report cannot be changed.');

        $rules = collect(MealReport::NARRATIVE)->mapWithKeys(fn ($label, $key) => ["narrative.$key" => ['nullable', 'string', 'max:20000']])->all();
        $data = $request->validate($rules);
        $report->update(['narrative' => array_merge($report->narrative ?? [], $data['narrative'] ?? [])]);

        return back()->with('success', 'Narrative saved.');
    }

    public function regenerate(Request $request, MealReport $report, MealReportService $service)
    {
        abort_unless(MealAccess::canView($request->user()), 403);
        abort_if($report->isApproved(), 422, 'An approved report cannot be regenerated.');

        $service->generate($report->type, $report->period_start->copy()->startOfDay(), $report->period_end->copy()->endOfDay(),
            $report->period_label, $report->filters ?? [], $request->user(), $report->auto_generated, $report);

        return back()->with('success', 'Figures refreshed with the latest data.');
    }

    public function approve(Request $request, MealReport $report, NotificationDispatcher $notify)
    {
        abort_unless(MealAccess::canManage($request->user()), 403);

        if (! $report->isApproved()) {
            $report->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
            if ($report->generator && $report->generated_by !== $request->user()->id) {
                $notify->notify($report->generator, 'meal_report', 'Report approved', $report->title.' was approved.', route('admin.meal.reports.show', $report));
            }
        }

        return back()->with('success', 'Report approved.');
    }

    public function reopen(Request $request, MealReport $report)
    {
        abort_unless(MealAccess::canManage($request->user()), 403);
        $report->update(['status' => 'draft', 'approved_by' => null, 'approved_at' => null]);

        return back()->with('success', 'Report reopened for changes.');
    }

    public function pdf(Request $request, MealReport $report)
    {
        abort_unless(MealAccess::canView($request->user()), 403);

        return Pdf::loadView('admin.me.reports.pdf', ['report' => $report->load(['generator:id,name', 'approver:id,name'])])
            ->setPaper('a4', 'landscape')
            ->download(str($report->title)->slug()->limit(80, '').'.pdf');
    }

    public function destroy(Request $request, MealReport $report)
    {
        abort_unless(MealAccess::canManage($request->user()), 403);
        $report->delete();

        return redirect()->route('admin.meal.reports.index')->with('success', 'Report deleted.');
    }

    public static function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(MealReportService::TYPES))],
            'period_date' => ['nullable', 'date'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'course_call_id' => ['nullable', 'integer', 'exists:course_calls,id'],
        ];
    }

    private function validated(Request $request): array
    {
        return $request->validate(self::rules());
    }
}
