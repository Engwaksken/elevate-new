<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\BulkDeletesRecords;
use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Cohort;
use App\Models\Course;
use App\Models\CourseApplication;
use App\Models\CourseCall;
use App\Models\CourseApplicationAnswer;
use App\Models\CourseCallQuestion;
use App\Models\Enrolment;
use App\Models\Programme;
use App\Models\Project;
use App\Models\SurveyResponse;
use App\Services\ParticipantHistoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CourseCallController extends Controller
{
    use ExportsTables;
    use BulkDeletesRecords;

    protected function bulkDeleteModel(): string
    {
        return CourseCall::class;
    }

    public function index(Request $request)
    {
        $q = CourseCall::with(['courses', 'cohort'])
            ->withCount('applications')
            ->latest();

        if ($search = trim((string) $request->get('search'))) {
            $q->where(function ($query) use ($search) {
                $query->where('title', 'like', "%{$search}%")
                    ->orWhereHas('courses', function ($courseQuery) use ($search) {
                        $courseQuery->where('title', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $q->where('status', $request->status);
        }

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Course Calls', $q, [
                'Course call' => 'title',
                'Included courses' => fn ($c) => $c->courses->pluck('title')->implode(', '),
                'Cohort' => 'cohort.name',
                'Status' => fn ($c) => ucfirst((string) $c->status),
                'Applications' => 'applications_count',
                'Opens' => 'opens_at',
                'Closes' => 'closes_at',
            ]);
        }

        return view('admin.course-calls.index', [
            'calls' => $q->paginate(20)->withQueryString(),

            /*
             * Only published/active learning courses may be attached to a new
             * Course Call.
             */
            'courses' => Course::query()
                ->where('status', 'published')
                ->orderBy('title')
                ->get(),

            'cohorts' => Cohort::orderBy('name')->get(),
            'programmes' => Programme::orderBy('name')->get(),
            'projects' => Project::orderBy('name')->get(),
            'assessments' => Assessment::orderBy('title')->get(),
            'surveys' => \App\Models\Survey::orderBy('title')->get(),
        ]);
    }

    public function show(CourseCall $courseCall)
    {
        $courseCall->load([
            'courses',
            'cohort',
            'programme',
            'project',
            'entryAssessment',
            'questions',
        ])->loadCount('applications');

        return view('admin.course-calls.show', compact('courseCall'));
    }

    public function edit(CourseCall $courseCall)
    {
        $courseCall->load('courses');

        return view('admin.course-calls.edit', [
            'courseCall' => $courseCall,
            'courses' => Course::query()
                ->where('status', 'published')
                ->orWhereIn('id', $courseCall->courses->pluck('id'))
                ->orderBy('title')
                ->get(),
            'cohorts' => Cohort::orderBy('name')->get(),
            'programmes' => Programme::orderBy('name')->get(),
            'projects' => Project::orderBy('name')->get(),
            'assessments' => Assessment::orderBy('title')->get(),
            'surveys' => \App\Models\Survey::orderBy('title')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $d = $this->validatedCall($request);

        $courseIds = collect($d['course_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        unset($d['course_ids']);

        $this->validateCoursesArePublished($courseIds);

        $d['created_by'] = auth()->id();

        /*
         * Keep course_id populated with the first selected course for legacy
         * code that has not yet been converted to the pivot relation.
         */
        $d['course_id'] = $courseIds[0] ?? null;

        $courseCall = DB::transaction(function () use ($d, $courseIds) {
            $courseCall = CourseCall::create($d);
            $courseCall->courses()->sync($courseIds);

            return $courseCall;
        });

        return redirect()
            ->route('admin.course-calls.show', $courseCall)
            ->with('success', 'Course call created.');
    }

    public function update(Request $request, CourseCall $courseCall)
    {
        $d = $this->validatedCall($request);

        $courseIds = collect($d['course_ids'])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        unset($d['course_ids']);

        $this->validateCoursesArePublished($courseIds);

        $d['course_id'] = $courseIds[0] ?? null;

        DB::transaction(function () use ($courseCall, $d, $courseIds): void {
            $courseCall->update($d);
            $courseCall->courses()->sync($courseIds);
        });

        // Keep already-issued participant IDs in step with the call's programme/project.
        $synced = app(\App\Services\EnrolmentIdentityService::class)->resyncForCall($courseCall->fresh());

        return redirect()
            ->route('admin.course-calls.show', $courseCall)
            ->with('success', 'Course call updated.'.($synced > 0 ? ' '.$synced.' participant ID(s) synced.' : ''));
    }

    public const QUESTION_TYPES = [
        'short_text' => 'Short answer',
        'long_text' => 'Paragraph',
        'single_choice' => 'Choose one (dropdown)',
        'multiple_choice' => 'Choose any (checkboxes)',
        'yes_no' => 'Yes / No',
        'number' => 'Number',
        'date' => 'Date',
    ];

    public function addQuestion(Request $request, CourseCall $courseCall)
    {
        $courseCall->questions()->create($this->validatedQuestion($request) + [
            'position' => (int) $courseCall->questions()->max('position') + 1,
        ]);

        return redirect()->to(route('admin.course-calls.show', $courseCall).'#questions')->with('success', 'Application question added.');
    }

    public function updateQuestion(Request $request, CourseCall $courseCall, CourseCallQuestion $question)
    {
        abort_unless($question->course_call_id === $courseCall->id, 404);
        $question->update($this->validatedQuestion($request, $question->id));

        return redirect()->to(route('admin.course-calls.show', $courseCall).'#questions')->with('success', 'Question updated.');
    }

    /** Move a question one place up or down. */
    public function moveQuestion(Request $request, CourseCall $courseCall, CourseCallQuestion $question)
    {
        abort_unless($question->course_call_id === $courseCall->id, 404);
        $direction = $request->validate(['direction' => 'required|in:up,down'])['direction'];

        DB::transaction(function () use ($courseCall, $question, $direction) {
            $ordered = $courseCall->questions()->orderBy('position')->orderBy('id')->get()->values();
            $index = $ordered->search(fn ($q) => $q->id === $question->id);
            $swap = $direction === 'up' ? $index - 1 : $index + 1;
            if ($index === false || ! isset($ordered[$swap])) {
                return;
            }
            $items = $ordered->all();
            [$items[$index], $items[$swap]] = [$items[$swap], $items[$index]];
            foreach (array_values($items) as $position => $item) {
                $item->update(['position' => $position + 1]);
            }
        });

        return redirect()->to(route('admin.course-calls.show', $courseCall).'#questions');
    }

    public function destroyQuestion(CourseCall $courseCall, CourseCallQuestion $question)
    {
        abort_unless($question->course_call_id === $courseCall->id, 404);

        $answered = CourseApplicationAnswer::where('course_call_question_id', $question->id)
            ->where(fn ($q) => $q->whereNotNull('answer_text')->orWhereNotNull('answer_json'))->exists();
        if ($answered) {
            return redirect()->to(route('admin.course-calls.show', $courseCall).'#questions')
                ->withErrors(['question' => 'Applicants have already answered this question, so it cannot be deleted. Edit it or make it optional instead.']);
        }

        $question->delete();

        return redirect()->to(route('admin.course-calls.show', $courseCall).'#questions')->with('success', 'Question deleted.');
    }

    private function validatedQuestion(Request $request, ?int $questionId = null): array
    {
        $bag = $questionId ? 'question'.$questionId : 'newQuestion';
        $d = $request->validateWithBag($bag, [
            'question_type' => 'required|in:'.implode(',', array_keys(self::QUESTION_TYPES)),
            'question_text' => 'required|string|max:1000',
            'options_text' => 'nullable|string|max:5000|required_if:question_type,single_choice,multiple_choice',
            'is_required' => 'nullable|boolean',
        ], ['options_text.required_if' => 'List the choices, one per line.']);

        $options = in_array($d['question_type'], ['single_choice', 'multiple_choice'], true)
            ? collect(preg_split('/\r\n|\r|\n/', (string) $d['options_text']))->map(fn ($v) => trim($v))->filter()->unique()->values()->all()
            : null;

        if ($options !== null && count($options) < 2) {
            throw \Illuminate\Validation\ValidationException::withMessages(['options_text' => 'Give at least two choices, one per line.'])->errorBag($bag);
        }

        return [
            'question_type' => $d['question_type'],
            'question_text' => trim($d['question_text']),
            'options' => $options,
            'is_required' => $request->boolean('is_required'),
        ];
    }

    public function destroy(CourseCall $courseCall)
    {
        abort_if(
            $courseCall->applications()->exists(),
            422,
            'A course call with applications cannot be deleted.'
        );

        $courseCall->delete();

        return redirect()
            ->route('admin.course-calls.index')
            ->with('success', 'Course call deleted.');
    }

    public function applications(Request $request, CourseCall $courseCall, ParticipantHistoryService $history)
    {
        /*
         * A general Course Call can contain several courses. Staff with the
         * permission may review it. Instructor course-specific restrictions
         * continue to be enforced at the individual approval/review stage.
         */
        abort_unless(
            auth()->user()->isSuperAdmin()
            || auth()->user()->hasPermission('applications.review'),
            403
        );

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Course Applications: '.$courseCall->title, $courseCall->applications()
                ->with(['user.profile.branch', 'assessmentAttempt', 'assessor'])
                ->latest(), [
                    'Participant' => 'user.name',
                    'Email' => 'user.email',
                    'Phone' => 'user.phone',
                    'Branch' => 'user.profile.branch.name',
                    'Status' => fn ($a) => ucfirst(str_replace('_', ' ', (string) $a->status)),
                    'Entry score' => 'entry_assessment_score',
                    'Application score' => 'application_score',
                    'Assessor' => 'assessor.name',
                    'Submitted' => 'submitted_at',
                    'Reviewer comments' => 'reviewer_comments',
                ], null, [], fn ($e) => $e->filename('course-applications-'.$courseCall->id));
        }

        $applications = $courseCall->applications()
            ->with(['user.profile.branch', 'assessmentAttempt', 'assessor'])
            ->latest()
            ->paginate(30);

        $users = $applications->getCollection()->pluck('user')->filter();

        $assessors = \App\Models\User::query()
            ->where('status', 'active')
            ->whereHas('roles', fn ($q) => $q->whereIn('slug', ['instructor', 'trainer']))
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('admin.course-applications.index', [
            'courseCall' => $courseCall->load([
                'courses',
                'entryAssessment',
            ]),
            'applications' => $applications,
            'assessors' => $assessors,
            'history' => $history->summaries($users),
            'duplicates' => $history->possibleDuplicates($users),
        ]);
    }

    public function review(Request $request, CourseApplication $application)
    {
        $application->load('courseCall.courses');

        $call = $application->courseCall;

        abort_unless(
            auth()->user()->isSuperAdmin()
            || auth()->user()->hasPermission('applications.review'),
            403
        );

        $d = $request->validate([
            'status' => 'required|in:submitted,shortlisted,approved,waitlisted,rejected',
            'application_score' => 'nullable|numeric|min:0|max:100',
            'reviewer_comments' => 'nullable|string|max:5000',
            /*
             * Because the call may contain multiple courses, approval requires
             * selecting the exact course the participant is being enrolled in.
             */
            'approved_course_id' => 'nullable|integer|exists:courses,id',
            'assessor_user_id' => 'nullable|integer|exists:users,id',
        ]);

        $approvedCourseId = isset($d['approved_course_id'])
            ? (int) $d['approved_course_id']
            : null;

        if ($d['status'] === 'approved') {
            if (! $approvedCourseId) {
                throw ValidationException::withMessages([
                    'approved_course_id' => 'Select the course this participant is being approved for.',
                ]);
            }

            if (! $call->courses->contains('id', $approvedCourseId)) {
                throw ValidationException::withMessages([
                    'approved_course_id' => 'The selected course is not part of this Course Call.',
                ]);
            }

            if (auth()->user()->hasRole('instructor')) {
                $assigned = DB::table('course_instructors')
                    ->where('course_id', $approvedCourseId)
                    ->where('user_id', auth()->id())
                    ->exists();

                abort_unless(
                    $assigned,
                    403,
                    'You may approve participants only into courses assigned to you.'
                );
            }
        }

        $attempt = null;

        if ($call->entry_assessment_id) {
            $attempt = AssessmentAttempt::query()
                ->where('assessment_id', $call->entry_assessment_id)
                ->where('user_id', $application->user_id)
                ->whereIn('status', ['submitted', 'graded'])
                ->latest('attempt_number')
                ->first();

            if ($attempt) {
                $application->entry_assessment_score = $attempt->percentage;
                $application->assessment_attempt_id = $attempt->id;
            }

            if ($d['status'] === 'approved') {
                if (! $attempt) {
                    throw ValidationException::withMessages([
                        'status' => 'The participant must complete the linked entry assessment before approval/enrolment.',
                    ]);
                }

                if ($attempt->status !== 'graded') {
                    throw ValidationException::withMessages([
                        'status' => 'The linked entry assessment must be graded before approval/enrolment.',
                    ]);
                }

                $approvedCourse = $call->courses->firstWhere('id', $approvedCourseId);
                $passMark = (float) ($approvedCourse->pass_mark ?? 0);

                if ((float) $attempt->percentage < $passMark) {
                    throw ValidationException::withMessages([
                        'status' => 'The participant scored '.number_format((float) $attempt->percentage, 2).'%, below the '.rtrim(rtrim(number_format($passMark, 2), '0'), '.').'% pass mark for this course.',
                    ]);
                }
            }
        }

        if ($call->entry_survey_id) {
            $surveyResponse = SurveyResponse::query()
                ->where('survey_id', $call->entry_survey_id)
                ->where('user_id', $application->user_id)
                ->where('status', 'submitted')
                ->latest('id')
                ->first();

            if ($surveyResponse) {
                $application->entry_assessment_score = $surveyResponse->percentage;
            }

            if ($d['status'] === 'approved') {
                if (! $surveyResponse) {
                    throw ValidationException::withMessages([
                        'status' => 'The participant must complete the linked entry survey before approval/enrolment.',
                    ]);
                }

                $approvedCourse = $call->courses->firstWhere('id', $approvedCourseId);
                $passMark = (float) ($approvedCourse->pass_mark ?? 0);

                if ((float) $surveyResponse->percentage < $passMark) {
                    throw ValidationException::withMessages([
                        'status' => 'The participant scored '.number_format((float) $surveyResponse->percentage, 2).'%, below the '.rtrim(rtrim(number_format($passMark, 2), '0'), '.').'% pass mark for this course.',
                    ]);
                }
            }
        }

        unset($d['approved_course_id']);

        $previousAssessor = (int) ($application->assessor_user_id ?? 0);

        $application->fill($d);
        $application->reviewed_by = auth()->id();
        $application->reviewed_at = now();
        $application->save();

        if (
            ! empty($d['assessor_user_id'])
            && (int) $application->assessor_user_id !== $previousAssessor
            && $assessor = \App\Models\User::find($d['assessor_user_id'])
        ) {
            app(\App\Services\NotificationDispatcher::class)->notify(
                $assessor,
                'assessment_assigned',
                'Entry assessment assigned',
                'You have been asked to assess '.($application->user?->name ?? 'a participant').' for "'.$call->title.'".',
                route('admin.course-calls.applications', $call),
                ['course_application_id' => $application->id, 'course_call_id' => $call->id]
            );
        }

        if ($d['status'] === 'approved') {
            if (
                $call->available_slots !== null
                && $call->applications()
                    ->where('status', 'approved')
                    ->whereNotNull('enrolled_at')
                    ->whereKeyNot($application->id)
                    ->count() >= $call->available_slots
            ) {
                throw ValidationException::withMessages([
                    'status' => 'This Course Call has reached its available enrolment slots.',
                ]);
            }

            $approvedCourse = $call->courses->firstWhere('id', $approvedCourseId);

            $attributes = ['cohort_id' => $call->cohort_id, 'progress_percent' => 0];

            // Set the source at creation time so the participant ID can use the
            // call's programme/project code.
            if (Schema::hasColumn('enrolments', 'source_type')) {
                $attributes['source_type'] = 'application';
                $attributes['source_id'] = $application->id;
            }

            app(\App\Services\EnrolmentService::class)->enrol($application->user, $approvedCourse, $attributes);

            $application->update(['enrolled_at' => now()]);
        }

        return back()->with('success', 'Application review saved.');
    }

    private function validatedCall(Request $request): array
    {
        return $request->validate([
            'course_ids' => ['required', 'array', 'min:1'],
            'course_ids.*' => ['integer', 'exists:courses,id'],

            'programme_id' => ['nullable', 'exists:programmes,id'],
            'project_id' => ['nullable', 'exists:projects,id'],
            'cohort_id' => ['nullable', 'exists:cohorts,id'],

            /*
             * A general multi-course Course Call does not use one global entry
             * assessment unless WITU intentionally selects one. It remains
             * optional for backwards compatibility.
             */
            'entry_assessment_id' => ['nullable', 'exists:assessments,id'],
            'entry_survey_id' => ['nullable', 'exists:surveys,id'],

            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'eligibility_criteria' => ['nullable', 'string'],
            'available_slots' => ['nullable', 'integer', 'min:1'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after_or_equal:opens_at'],
            'status' => ['required', 'in:draft,published,closed,archived'],
        ]);
    }

    private function validateCoursesArePublished(array $courseIds): void
    {
        $publishedCount = Course::query()
            ->whereIn('id', $courseIds)
            ->where('status', 'published')
            ->count();

        if ($publishedCount !== count($courseIds)) {
            throw ValidationException::withMessages([
                'course_ids' => 'Only active/published courses can be included in a Course Call.',
            ]);
        }
    }
}
