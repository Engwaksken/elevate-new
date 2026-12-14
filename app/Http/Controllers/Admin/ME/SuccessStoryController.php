<?php

namespace App\Http\Controllers\Admin\ME;

use App\Http\Controllers\Controller;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\Programme;
use App\Models\Project;
use App\Models\SuccessStory;
use App\Services\Meal\SuccessStoryService;
use App\Support\MealAccess;
use Illuminate\Http\Request;

/** Success stories: anyone on staff may submit; MEAL managers approve. */
class SuccessStoryController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $canView = MealAccess::canView($user);

        $stories = SuccessStory::with(['participant:id,name', 'programme:id,name', 'submitter:id,name', 'reviewer:id,name'])
            ->when(! $canView, fn ($q) => $q->where('submitted_by', $user->id))
            ->when($request->get('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->get('programme_id'), fn ($q, $id) => $q->where('programme_id', $id))
            ->when(trim((string) $request->get('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('participant_name', 'like', "%{$s}%")))
            ->latest()->paginate(20)->withQueryString();

        return view('admin.me.stories.index', [
            'stories' => $stories,
            'canManage' => MealAccess::canManage($user),
            'programmes' => Programme::orderBy('name')->pluck('name', 'id'),
            'projects' => Project::orderBy('name')->pluck('name', 'id'),
            'cohorts' => Cohort::orderBy('name')->pluck('name', 'id'),
            'courses' => Course::orderBy('title')->pluck('title', 'id'),
            'counts' => SuccessStory::query()->when(! $canView, fn ($q) => $q->where('submitted_by', $user->id))
                ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function store(Request $request, SuccessStoryService $stories)
    {
        $data = $request->validate(SuccessStoryService::rules());
        $stories->submit($data, $request->user());

        return back()->with('success', 'Story submitted for review.');
    }

    public function update(Request $request, SuccessStory $story)
    {
        abort_unless(MealAccess::canManage($request->user()) || ($story->submitted_by === $request->user()->id && $story->status !== 'approved'), 403);

        $story->update(SuccessStoryService::clean($request->validate(SuccessStoryService::rules())));

        return back()->with('success', 'Story updated.');
    }

    public function review(Request $request, SuccessStory $story, SuccessStoryService $stories)
    {
        abort_unless(MealAccess::canManage($request->user()), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ]);

        $error = $stories->review($story, $data['decision'], $data['review_note'] ?? null, $request->user());

        return $error ? back()->withErrors(['decision' => $error]) : back()->with('success', 'Story '.$data['decision'].'.');
    }

    public function destroy(Request $request, SuccessStory $story)
    {
        abort_unless(MealAccess::canManage($request->user()) || ($story->submitted_by === $request->user()->id && $story->status !== 'approved'), 403);
        $story->delete();

        return back()->with('success', 'Story deleted.');
    }
}
