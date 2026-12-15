<?php

namespace App\Http\Controllers\Api\V1\Participant;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Course;
use App\Models\CourseAnnouncement;
use App\Models\Enrolment;
use App\Models\LearningFile;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\MentorshipSession;
use App\Models\ParticipantDeviceToken;
use App\Exceptions\ParticipantRuleException;
use App\Services\Learning\ModuleAccessService;
use App\Services\Participant\ParticipantAssignmentService;
use App\Services\Participant\ParticipantLessonService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ParticipantController extends Controller
{
    /** How long after a mentorship session the mentee may confirm attendance. */
    private const ATTENDANCE_WINDOW_DAYS = 14;

    public function __construct(
        private readonly ParticipantLessonService $lessonService,
        private readonly ModuleAccessService $moduleAccess,
        private readonly ParticipantAssignmentService $assignments
    ) {
    }

    public function me(Request $request)
    {
        $user = $request->user()->load('profile');

        return response()->json([
            'user' => array_merge($user->toArray(), [
                'email_verified' => $user->hasVerifiedEmail(),
            ]),
        ]);
    }

    public function dashboard(Request $request)
    {
        $user = $request->user();

        $enrolments = Enrolment::query()->active()
            ->with('course')
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        $courseIds = $enrolments->pluck('course_id');

        $unread = DB::table('user_notifications')
            ->where('user_id', $user->id)
            ->whereNotIn('type', \App\Models\UserNotification::participantHiddenTypes())
            ->whereNull('read_at')
            ->count();

        $nextSession = $this->mentorshipBase($user->id)
            ->where('ms.scheduled_at', '>=', now())
            ->where('ms.status', 'scheduled')
            ->orderBy('ms.scheduled_at')
            ->first();

        return response()->json([
            'summary' => [
                'courses' => $enrolments->count(),
                'in_progress' => $enrolments->where('status', 'in_progress')->count(),
                'completed' => $enrolments->where('status', 'completed')->count(),
                'pending_assignments' => $this->pendingAssignmentsCount($user, $courseIds),
                'unread_notifications' => $unread,
            ],
            'courses' => $enrolments->map(fn ($enrolment) => [
                'enrolment_code' => $enrolment->enrolment_code,
                'participant_code' => $enrolment->enrolment_code,
                'id' => $enrolment->course?->id,
                'title' => $enrolment->course?->title,
                'status' => $enrolment->status,
                'progress_percent' => (float) $enrolment->progress_percent,
            ])->values(),
            'next_mentorship_session' => $this->presentSession($nextSession),
            'last_synced_at' => now()->toIso8601String(),
        ]);
    }

    public function courses(Request $request)
    {
        $user = $request->user();

        $query = Course::query()
            ->where('status', 'published')
            ->whereHas('enrolments', fn ($q) => $q->active()->where('user_id', $user->id))
            ->with(['cohorts' => fn ($q) => $q->active(), 'branches'])
            ->withCount('modules');

        if ($request->filled('search')) {
            $term = trim((string) $request->get('search'));
            $query->where(fn ($q) => $q->where('title', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"));
        }

        if ($request->filled('updated_since')) {
            $query->where('updated_at', '>', $request->get('updated_since'));
        }

        return response()->json($query->orderBy('title')->paginate(20));
    }

    /**
     * Published assignments, quizzes and exams not yet past the participant's own
     * due date (cohort deadline or approved extension included).
     */
    private function pendingAssignmentsCount($user, $courseIds): int
    {
        $assessments = Assessment::query()
            ->whereIn('course_id', $courseIds)
            ->visibleToParticipant($user)
            ->whereIn('type', ['assignment','quiz','exam'])
            ->get(['id', 'due_at']);

        $context = $this->assignments->context($user, $assessments->pluck('id'));

        return $assessments->filter(function ($assessment) use ($context) {
            $due = $this->assignments->effectiveDueAt($assessment, $context);

            return $due === null || $due->gte(now());
        })->count();
    }

    public function course(Request $request, Course $course)
    {
        $this->ensureParticipantOwnsCourse($request, $course);

        $user = $request->user();
        $enrolment = Enrolment::active()->where('course_id', $course->id)->where('user_id', $user->id)->first();
        $cohortId = $enrolment?->cohort_id ? (int) $enrolment->cohort_id : null;

        $course->load([
            'cohorts' => fn ($q) => $q->active(),
            'branches',
            'modules' => fn ($q) => $q->where('is_published', true)->orderBy('position'),
            'modules.lessons' => fn ($q) => $q->where('is_published', true)->visibleToCohort($cohortId, (int) $user->id)->orderBy('position'),
            'assessments' => fn ($q) => $q->where('is_published', true)->visibleToCohort($cohortId, (int) $user->id)->with('cohort:id,name')->orderBy('due_at'),
            'announcements' => fn ($q) => $q->current()->visibleToCohort($cohortId)->latest('published_at'),
        ]);

        // A module with no lesson she can see is left out altogether.
        $course->setRelation('modules', $course->modules->filter(fn ($module) => $module->lessons->isNotEmpty())->values());

        $lessonIds = $course->modules->flatMap(fn ($module) => $module->lessons->pluck('id'));

        app(\App\Services\Learning\LearningFileService::class)->syncLessons($course->modules->flatMap->lessons);
        $learningFiles = LearningFile::whereIn('lesson_id', $lessonIds)->orderBy('id')->get()->groupBy('lesson_id');
        $progressRows = LessonProgress::where('user_id', $user->id)->whereIn('lesson_id', $lessonIds)->get()->keyBy('lesson_id');

        $payload = $course->toArray();
        $payload['timetable'] = app(\App\Services\CourseTimetableService::class)->forParticipant($course, $cohortId, (int) $user->id);

        $payload['enrolment'] = $enrolment ? [
            'enrolment_code' => $enrolment->enrolment_code,
            'participant_code' => $enrolment->enrolment_code,
            'status' => $enrolment->status,
            'progress_percent' => (float) $enrolment->progress_percent,
        ] : null;

        // Lessons are serialised through the shared presenter so the app gets an
        // authenticated resource_url (API download route) instead of a public /storage URL.
        // Only modules she can open now are sent; locked_modules_count says how many more will open.
        $openModules = $course->modules->filter(fn ($module) => $this->moduleAccess->canAccess($module, $user))->values();
        $payload['locked_modules_count'] = $course->modules->count() - $openModules->count();
        $payload['modules'] = $openModules->map(function ($module) use ($user, $learningFiles, $progressRows) {
            $locked = false;
            $moduleData = $module->withoutRelations()->toArray();
            $moduleData['is_locked'] = $locked;
            $moduleData['lessons'] = $module->lessons->map(fn ($lesson) => $this->lessonService->present(
                $lesson->setRelation('module', $module),
                $user,
                $learningFiles->get($lesson->id, collect()),
                $progressRows->get($lesson->id) ?? new LessonProgress(),
                $locked,
                true
            ))->values()->all();

            return $moduleData;
        })->values()->all();

        // Assessments in modules she cannot open yet (unpublished or locked) are left out.
        $assessmentAccess = app(\App\Services\Learning\AssessmentAccess::class);
        $payload['assessments'] = $this->assignments
            ->presentMany($course->assessments->filter(fn ($a) => $assessmentAccess->canOpen($user, $a->setRelation('course', $course), false))->values(), $user)
            ->all();

        return response()->json(['course' => $payload]);
    }

    public function assignments(Request $request)
    {
        $courseIds = Enrolment::active()->where('user_id', $request->user()->id)->pluck('course_id');

        $query = Assessment::query()
            ->with('course:id,title')
            ->whereIn('course_id', $courseIds)
            ->visibleToParticipant($request->user())->with('cohort:id,name');

        if ($request->filled('type')) {
            $query->where('type', $request->get('type'));
        }

        if ($request->filled('updated_since')) {
            $query->where('updated_at', '>', $request->get('updated_since'));
        }

        $page = $query->orderByRaw('due_at IS NULL, due_at ASC')->paginate(20);
        $context = $this->assignments->context($request->user(), $page->getCollection()->pluck('id'));

        return response()->json(
            $page->through(fn ($assessment) => $this->assignments->present($assessment, $context))
        );
    }

    public function submitAssignment(Request $request, Assessment $assessment)
    {
        $user = $request->user();
        $this->ensureParticipantOwnsCourse($request, $assessment->course);
        abort_unless($assessment->is_published, 404, 'Assessment not found.');
        app(\App\Services\Learning\AssessmentAccess::class)->authorize($user, $assessment, false);

        $data = $request->validate([
            'submission_text' => ['nullable','string'],
            'submission_links' => ['nullable','array','max:20'],
            'submission_links.*' => ['required','url','max:2000'],
            'client_submission_id' => ['nullable','string','max:190'],
            // When a queued offline submission was made on the device (offline grace window).
            'client_created_at' => ['nullable','date'],
        ] + app(\App\Services\Learning\LearningFileService::class)
            ->submissionRules($assessment, 'submission_files', 'submission_file'),
            app(\App\Services\Learning\LearningFileService::class)
                ->submissionMessages($assessment, 'submission_files'));

        $result = $this->assignments->submit(
            $user,
            $assessment,
            $data['submission_text'] ?? null,
            app(\App\Services\Learning\LearningFileService::class)
                ->uploadedFiles($request, 'submission_file', 'submission_files'),
            $data['client_submission_id'] ?? null,
            ! empty($data['client_created_at']) ? Carbon::parse($data['client_created_at']) : null,
            $data['submission_links'] ?? []
        );

        // Files are presented with authenticated download URLs (never storage paths).
        $attempt = $result['attempt']->withoutRelations()->toArray()
            + ['files' => $this->lessonService->presentAttemptFiles($result['attempt'])];

        if ($result['duplicate']) {
            return response()->json([
                'message' => 'Submission already received.',
                'attempt' => $attempt,
                'duplicate' => true,
            ]);
        }

        return response()->json(['message' => 'Submission received.', 'attempt' => $attempt], 201);
    }

    /**
     * POST /assignments/{assessment}/extension-requests
     */
    public function requestExtension(Request $request, Assessment $assessment)
    {
        $this->ensureParticipantOwnsCourse($request, $assessment->course);
        abort_unless($assessment->is_published, 404, 'Assessment not found.');
        app(\App\Services\Learning\AssessmentAccess::class)->authorize($request->user(), $assessment, false);

        $data = $request->validate([
            'reason' => ['required','string','min:10','max:1000'],
            'requested_due_at' => ['nullable','date','after:now'],
        ]);

        $extension = $this->assignments->createExtensionRequest(
            $request->user(),
            $assessment,
            trim($data['reason']),
            ! empty($data['requested_due_at']) ? Carbon::parse($data['requested_due_at']) : null
        );

        return response()->json([
            'message' => 'Extension request sent to your instructor.',
            'extension_request' => $extension->toApiArray(),
        ], 201);
    }

    public function mentorship(Request $request)
    {
        $userId = $request->user()->id;

        $matches = DB::table('mentor_matches as mm')
            ->join('users as mentor', 'mentor.id', '=', 'mm.mentor_user_id')
            ->leftJoin('mentor_profiles as mp', 'mp.user_id', '=', 'mentor.id')
            ->where('mm.mentee_user_id', $userId)
            ->select(
                'mm.id','mm.status','mm.start_date','mm.end_date','mm.updated_at',
                'mentor.id as mentor_id','mentor.name as mentor_name','mentor.email as mentor_email',
                'mp.organisation','mp.job_title','mp.industry','mp.professional_bio'
            )
            ->orderByDesc('mm.id')
            ->get();

        $sessions = $this->mentorshipBase($userId)
            ->orderBy('ms.scheduled_at')
            ->get()
            ->map(fn ($session) => $this->presentSession($session, true));

        $goals = DB::table('mentorship_goals as mg')
            ->join('mentor_matches as mm', 'mm.id', '=', 'mg.mentor_match_id')
            ->where('mm.mentee_user_id', $userId)
            ->select('mg.*')
            ->orderBy('mg.target_date')
            ->get();

        return response()->json([
            'matches' => $matches,
            'sessions' => $sessions,
            'goals' => $goals,
        ]);
    }

    /**
     * POST /mentorship/sessions/{session}/attendance: the mentee confirms her own attendance.
     * Only mentee_attended is set; the session status is left to the mentor/staff.
     */
    public function confirmMentorshipAttendance(Request $request, int $session)
    {
        $data = $request->validate(['attended' => ['required','boolean']]);
        $userId = $request->user()->id;

        $model = MentorshipSession::with('match')->find($session);
        abort_unless($model, 404, 'Mentorship session not found.');
        abort_unless((int) $model->match?->mentee_user_id === (int) $userId, 403, 'You are not the mentee for this session.');

        if ($model->status === 'cancelled') {
            throw new ParticipantRuleException('This session was cancelled.', 'session_cancelled');
        }

        if ($model->scheduled_at->isFuture()) {
            throw new ParticipantRuleException('This session has not started yet.', 'session_not_started');
        }

        if ($model->scheduled_at->lt(now()->subDays(self::ATTENDANCE_WINDOW_DAYS))) {
            throw new ParticipantRuleException(
                'Attendance can only be confirmed within 14 days of the session.',
                'attendance_window_closed'
            );
        }

        $model->mentee_attended = (bool) $data['attended'];
        $model->save();

        $row = $this->mentorshipBase($userId)->where('ms.id', $model->id)->first();

        return response()->json([
            'message' => 'Attendance recorded.',
            'session' => $this->presentSession($row, true),
        ]);
    }

    public function jobs(Request $request)
    {
        $userId = $request->user()->id;

        $query = DB::table('jobs as j')
            ->join('employers as e', 'e.id', '=', 'j.employer_id')
            ->leftJoin('saved_jobs as sj', function ($join) use ($userId) {
                $join->on('sj.job_id', '=', 'j.id')
                    ->where('sj.user_id', '=', $userId);
            })
            ->where('j.status', 'published')
            ->whereNull('j.deleted_at')
            ->where(function ($q) {
                $q->whereNull('j.application_deadline')
                    ->orWhere('j.application_deadline', '>=', today());
            })
            ->select(
                'j.id','j.title','j.category','j.industry','j.location','j.country',
                'j.employment_type','j.work_arrangement','j.experience_level',
                'j.education_level','j.description','j.requirements','j.skills',
                'j.application_deadline','j.published_at','j.updated_at',
                'e.company_name',
                DB::raw('CASE WHEN sj.job_id IS NULL THEN 0 ELSE 1 END as is_saved')
            );

        if ($request->filled('search')) {
            $term = trim((string) $request->get('search'));
            $query->where(function ($q) use ($term) {
                $q->where('j.title','like',"%{$term}%")
                    ->orWhere('j.category','like',"%{$term}%")
                    ->orWhere('j.location','like',"%{$term}%")
                    ->orWhere('e.company_name','like',"%{$term}%");
            });
        }

        if ($request->filled('updated_since')) {
            $query->where('j.updated_at', '>', $request->get('updated_since'));
        }

        return response()->json($query->orderByDesc('j.published_at')->paginate(20));
    }

    public function saveJob(Request $request, int $job)
    {
        abort_unless(
            DB::table('jobs')->where('id',$job)->where('status','published')->whereNull('deleted_at')->exists(),
            404,
            'Job not found or no longer open.'
        );

        DB::table('saved_jobs')->updateOrInsert(
            ['user_id'=>$request->user()->id,'job_id'=>$job],
            ['created_at'=>now(),'updated_at'=>now()]
        );

        return response()->json(['message'=>'Job saved.']);
    }

    public function unsaveJob(Request $request, int $job)
    {
        DB::table('saved_jobs')
            ->where('user_id',$request->user()->id)
            ->where('job_id',$job)
            ->delete();

        return response()->json(['message'=>'Job removed from saved jobs.']);
    }

    public function events(Request $request)
    {
        $user = $request->user();
        $courseIds = Enrolment::active()->where('user_id',$user->id)->pluck('course_id');
        $cohortIds = Enrolment::active()->where('user_id',$user->id)->whereNotNull('cohort_id')->pluck('cohort_id');

        $query = DB::table('events')
            ->where('is_published', true)
            ->whereNull('deleted_at')
            ->where('starts_at', '>=', now()->subDay())
            ->where(function ($q) use ($courseIds,$cohortIds) {
                $q->whereNull('course_id')
                    ->whereNull('cohort_id')
                    ->orWhereIn('course_id',$courseIds)
                    ->orWhereIn('cohort_id',$cohortIds);
            });

        if ($request->filled('updated_since')) {
            $query->where('updated_at','>',$request->get('updated_since'));
        }

        return response()->json($query->orderBy('starts_at')->paginate(20));
    }

    public function notifications(Request $request)
    {
        $query = DB::table('user_notifications')
            ->where('user_id',$request->user()->id)
            ->whereNotIn('type', \App\Models\UserNotification::participantHiddenTypes());

        if ($request->boolean('unread_only')) {
            $query->whereNull('read_at');
        }

        if ($request->filled('updated_since')) {
            $query->where('updated_at','>',$request->get('updated_since'));
        }

        return response()->json($query->latest()->paginate(30));
    }

    public function markNotificationRead(Request $request, int $notification)
    {
        $updated = DB::table('user_notifications')
            ->where('id',$notification)
            ->where('user_id',$request->user()->id)
            ->update(['read_at'=>now(),'updated_at'=>now()]);

        abort_unless($updated || DB::table('user_notifications')
            ->where('id',$notification)
            ->where('user_id',$request->user()->id)
            ->exists(),404,'Notification not found.');

        return response()->json(['message'=>'Notification marked as read.']);
    }

    public function announcements(Request $request)
    {
        $enrolments = Enrolment::active()->where('user_id', $request->user()->id)->get(['course_id', 'cohort_id']);

        $query = CourseAnnouncement::query()
            ->with('course:id,title')
            ->forEnrolments($enrolments)
            ->current();

        if ($request->filled('updated_since')) {
            $query->where('updated_at', '>', $request->get('updated_since'));
        }

        return response()->json($query->latest('published_at')->paginate(20));
    }

    public function processOfflineActions(Request $request)
    {
        // The Flutter app posts {"actions":[...]}; the PWA posts {"operations":[...]}.
        // Accept both, and "client_action_id" as an alias of "client_operation_id".
        if (! $request->has('operations') && is_array($request->input('actions'))) {
            $request->merge([
                'operations' => collect($request->input('actions'))
                    ->map(fn ($item) => is_array($item) ? $item + [
                        'client_operation_id' => $item['client_action_id'] ?? null,
                    ] : $item)
                    ->all(),
            ]);
        }

        $data = $request->validate([
            'operations' => ['required','array','max:100'],
            'operations.*.client_operation_id' => ['required','string','max:190'],
            'operations.*.type' => ['required','string','in:lesson_progress,save_job,unsave_job,notification_read,assignment_submission'],
            'operations.*.payload' => ['nullable','array'],
            'operations.*.client_created_at' => ['nullable','date'],
        ]);

        $results = [];

        foreach ($data['operations'] as $operation) {
            $existing = DB::table('mobile_sync_operations')
                ->where('user_id',$request->user()->id)
                ->where('client_operation_id',$operation['client_operation_id'])
                ->first();

            if ($existing) {
                $results[] = [
                    'client_operation_id'=>$operation['client_operation_id'],
                    'status'=>'duplicate',
                    'result'=>$existing->result ? json_decode($existing->result,true) : null,
                ];
                continue;
            }

            try {
                $payload = $operation['payload'] ?? [];
                $result = match ($operation['type']) {
                    'lesson_progress' => $this->offlineLessonProgress($request, $payload),
                    'assignment_submission' => $this->offlineAssignmentSubmission(
                        $request,
                        $payload,
                        $operation['client_operation_id'],
                        $operation['client_created_at'] ?? ($payload['client_created_at'] ?? null)
                    ),
                    'save_job' => $this->saveJob($request,(int)($payload['job_id'] ?? 0))->getData(true),
                    'unsave_job' => $this->unsaveJob($request,(int)($payload['job_id'] ?? 0))->getData(true),
                    'notification_read' => $this->markNotificationRead($request,(int)($payload['notification_id'] ?? 0))->getData(true),
                };

                DB::table('mobile_sync_operations')->insert([
                    'user_id'=>$request->user()->id,
                    'client_operation_id'=>$operation['client_operation_id'],
                    'operation_type'=>$operation['type'],
                    'payload'=>json_encode($payload),
                    'status'=>'processed',
                    'result'=>json_encode($result),
                    'processed_at'=>now(),
                    'created_at'=>now(),
                    'updated_at'=>now(),
                ]);

                $results[] = [
                    'client_operation_id'=>$operation['client_operation_id'],
                    'status'=>'processed',
                    'result'=>$result,
                ];
            } catch (HttpExceptionInterface $e) {
                $results[] = [
                    'client_operation_id'=>$operation['client_operation_id'],
                    'status'=>'failed',
                    'code'=>$e->getStatusCode(),
                    'message'=>$e->getMessage() ?: 'The operation could not be processed.',
                ] + ($e instanceof ParticipantRuleException ? ['error_code'=>$e->errorCode] : []);
            } catch (ModelNotFoundException $e) {
                $results[] = [
                    'client_operation_id'=>$operation['client_operation_id'],
                    'status'=>'failed',
                    'code'=>404,
                    'message'=>'The item referenced by this operation no longer exists.',
                ];
            } catch (\Throwable $e) {
                report($e);
                $results[] = [
                    'client_operation_id'=>$operation['client_operation_id'],
                    'status'=>'failed',
                    'code'=>500,
                    'message'=>'The operation could not be processed.',
                ];
            }
        }

        return response()->json(['results'=>$results,'server_time'=>now()->toIso8601String()]);
    }

    public function sync(Request $request)
    {
        // "since" is accepted as an alias (used by the Flutter app).
        if (! $request->filled('last_synced_at') && $request->filled('since')) {
            $request->merge(['last_synced_at' => $request->get('since')]);
        }

        $request->validate(['last_synced_at'=>['nullable','date']]);

        $user = $request->user();
        $since = $request->get('last_synced_at');

        $enrolments = Enrolment::active()->where('user_id',$user->id)->get();
        $courseIds = $enrolments->pluck('course_id');
        $cohortIds = $enrolments->pluck('cohort_id')->filter();

        // Enrolments added or changed since the last sync bring their whole
        // course with them: an older course's own updated_at is before $since,
        // so it would otherwise never reach the app.
        $newEnrolments = $since ? $enrolments->filter(fn ($e) => $e->updated_at && $e->updated_at->gt($since)) : collect();
        $newCourseIds = $newEnrolments->pluck('course_id')->unique()->values();
        $newCohortIds = $newEnrolments->pluck('cohort_id')->filter()->unique()->values();
        $changedOrNew = fn ($q) => $q->where(fn ($q) => $q->where('updated_at','>',$since)->orWhereIn('course_id',$newCourseIds));

        // A first sync (no $since) sends only what is current: deleted rows,
        // closed jobs, old events and old notifications are only needed to
        // update an existing cache, and they made first sign-in slow on
        // phones with little data.
        $courses = Course::query()
            ->when($since, fn ($q) => $q->withTrashed()->where(fn ($q) => $q->where('updated_at','>',$since)->orWhereIn('id',$newCourseIds)))
            ->whereIn('id',$courseIds)
            ->get();

        $assignments = Assessment::whereIn('course_id',$courseIds)
            ->visibleToParticipant($user)->with('cohort:id,name')
            ->when($since, $changedOrNew)
            ->get();

        $announcements = CourseAnnouncement::query()
            ->when($since, fn ($q) => $changedOrNew($q->withTrashed()))
            ->forEnrolments($enrolments)
            ->get();

        $jobs = DB::table('jobs')
            ->when($since,
                fn ($q) => $q->where('updated_at','>',$since)->where(function ($q) {
                    $q->where('status','published')->orWhereNotNull('deleted_at');
                }),
                fn ($q) => $q->where('status','published')->whereNull('deleted_at')
                    ->where(fn ($q) => $q->whereNull('application_deadline')->orWhere('application_deadline','>=',today()->toDateString()))
                    ->latest('id')->limit(100)
            )
            ->get();

        $events = DB::table('events')
            ->when($since,
                fn ($q) => $q->where(fn ($q) => $q->where('updated_at','>',$since)
                    ->orWhereIn('course_id',$newCourseIds)
                    ->orWhereIn('cohort_id',$newCohortIds)),
                fn ($q) => $q->where('is_published',1)->whereNull('deleted_at')
                    ->where(fn ($q) => $q->where('starts_at','>=',now()->subDays(30))->orWhere('ends_at','>=',now()))
            )
            ->where(function ($q) use ($courseIds,$cohortIds) {
                $q->whereNull('course_id')->whereNull('cohort_id')
                    ->orWhereIn('course_id',$courseIds)
                    ->orWhereIn('cohort_id',$cohortIds);
            })
            ->get();

        $notifications = DB::table('user_notifications')
            ->where('user_id',$user->id)
            ->whereNotIn('type', \App\Models\UserNotification::participantHiddenTypes())
            ->when($since,
                fn ($q) => $q->where('updated_at','>',$since),
                fn ($q) => $q->latest('id')->limit(100)
            )
            ->get();

        $mentorship = $this->mentorshipBase($user->id)
            ->when($since, fn ($q) => $q->where('ms.updated_at','>',$since))
            ->get();

        $lessonProgress = DB::table('lesson_progress')
            ->where('user_id',$user->id)
            ->when($since, fn ($q) => $q->where('updated_at','>',$since))
            ->get();

        $reminders = collect();
        $presentedAssignments = $this->assignments->presentMany($assignments, $user);

        // Each participant's own due date: cohort deadline or approved extension included.
        foreach ($presentedAssignments->whereNotNull('effective_due_at') as $item) {
            $reminders->push([
                'type'=>'assignment_deadline',
                'source_id'=>$item['id'],
                'title'=>$item['title'],
                'scheduled_at'=>$item['effective_due_at'],
            ]);
        }

        foreach ($mentorship->where('status','scheduled') as $item) {
            $reminders->push([
                'type'=>'mentorship_session',
                'source_id'=>$item->id,
                'title'=>$item->title,
                'scheduled_at'=>$item->scheduled_at,
            ]);
        }

        foreach ($events->where('is_published',1) as $item) {
            if ($item->starts_at) {
                $reminders->push([
                    'type'=>'event',
                    'source_id'=>$item->id,
                    'title'=>$item->title,
                    'scheduled_at'=>$item->starts_at,
                ]);
            }
        }

        return response()->json([
            'server_time'=>now()->toIso8601String(),
            'last_synced_at'=>now()->toIso8601String(),
            'enrolments'=>$enrolments,
            'courses'=>$courses,
            'assignments'=>$presentedAssignments,
            'announcements'=>$announcements,
            'mentorship'=>$mentorship->map(fn ($session) => $this->presentSession($session))->values(),
            'jobs'=>$jobs,
            'events'=>$events,
            'notifications'=>$notifications,
            'lesson_progress'=>$lessonProgress,
            'local_reminders'=>$reminders->values(),
            'timetable_reminders' => app(\App\Services\TimetableReminderService::class)->forParticipant($user),
        ]);
    }

    public function deviceToken(Request $request)
    {
        // The Flutter app sends "fcm_token"; accept it as an alias of "token".
        if (! $request->filled('token') && $request->filled('fcm_token')) {
            $request->merge(['token' => $request->input('fcm_token')]);
        }

        $data = $request->validate([
            'device_id'=>['required','string','max:190'],
            'token'=>['required','string','max:4000'],
            'platform'=>['required','in:android,ios,web'],
            'app_version'=>['nullable','string','max:50'],
        ]);

        $device = ParticipantDeviceToken::updateOrCreate(
            ['user_id'=>$request->user()->id,'device_id'=>$data['device_id']],
            [
                'token'=>$data['token'],
                'platform'=>$data['platform'],
                'app_version'=>$data['app_version'] ?? null,
                'last_seen_at'=>now(),
            ]
        );

        return response()->json(['message'=>'Device registered.','device'=>$device]);
    }

    public function removeDeviceToken(Request $request)
    {
        $data = $request->validate([
            'device_id'=>['required','string','max:190'],
        ]);

        $deleted = ParticipantDeviceToken::where('user_id',$request->user()->id)
            ->where('device_id',$data['device_id'])
            ->delete();

        return response()->json([
            'message'=>$deleted ? 'Device unregistered.' : 'Device was not registered.',
            'removed'=>(bool) $deleted,
        ]);
    }

    /**
     * Apply a queued lesson_progress operation (payload: lesson_id, completed, time_spent_seconds).
     */
    private function offlineLessonProgress(Request $request, array $payload): array
    {
        $lesson = Lesson::findOrFail((int) ($payload['lesson_id'] ?? 0));
        $user = $request->user();

        $this->lessonService->authorize($user, $lesson);

        abort_if(
            (isset($payload['time_spent_seconds_delta']) && (int) $payload['time_spent_seconds_delta'] < 0)
            || (isset($payload['time_spent_seconds']) && (int) $payload['time_spent_seconds'] < 0),
            422,
            'Time spent cannot be negative.'
        );

        // "completed" omitted = leave completion unchanged (reading-time only operation).
        $completed = array_key_exists('completed', $payload) && $payload['completed'] !== null
            ? filter_var($payload['completed'], FILTER_VALIDATE_BOOLEAN)
            : null;

        return $this->lessonService->saveProgress(
            $user,
            $lesson,
            $completed,
            $this->lessonService->secondsToAdd($payload)
        );
    }

    /**
     * Apply a queued assignment_submission operation
     * (payload: assessment_id, submission_text, submission_links, client_created_at).
     */
    private function offlineAssignmentSubmission(Request $request, array $payload, string $clientOperationId, ?string $clientCreatedAt): array
    {
        $assessment = Assessment::with('course')->findOrFail((int) ($payload['assessment_id'] ?? 0));
        $this->ensureParticipantOwnsCourse($request, $assessment->course);
        abort_unless($assessment->is_published, 404, 'Assessment not found.');
        app(\App\Services\Learning\AssessmentAccess::class)->authorize($request->user(), $assessment, false);

        $text = isset($payload['submission_text']) ? (string) $payload['submission_text'] : null;
        $links = $payload['submission_links'] ?? [];
        if (! is_array($links) || count($links) > 20 || collect($links)->contains(fn ($link) => ! is_string($link) || strlen($link) > 2000 || ! filter_var($link, FILTER_VALIDATE_URL))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['submission_links' => 'Provide up to 20 valid web links.']);
        }
        $createdAt = null;

        if ($clientCreatedAt) {
            try {
                $createdAt = Carbon::parse($clientCreatedAt);
            } catch (\Throwable) {
                $createdAt = null;
            }
        }

        $result = $this->assignments->submit($request->user(), $assessment, $text, null, $clientOperationId, $createdAt, $links);

        return [
            'message' => $result['duplicate'] ? 'Submission already received.' : 'Submission received.',
            'attempt' => $result['attempt']->toArray(),
            'duplicate' => $result['duplicate'],
        ];
    }

    /**
     * Normalise a mentorship session row for the app.
     */
    private function presentSession(?object $session, bool $withConfirmFlag = false): ?array
    {
        if (! $session) {
            return null;
        }

        $data = (array) $session;
        $data['mentee_attended'] = $session->mentee_attended === null ? null : (bool) $session->mentee_attended;
        $data['mentor_attended'] = $session->mentor_attended === null ? null : (bool) $session->mentor_attended;

        if ($withConfirmFlag) {
            $scheduled = $session->scheduled_at ? Carbon::parse($session->scheduled_at) : null;
            $data['can_confirm_attendance'] = $scheduled !== null
                && $session->status !== 'cancelled'
                && $scheduled->lte(now())
                && $scheduled->gte(now()->subDays(self::ATTENDANCE_WINDOW_DAYS));
        }

        return $data;
    }

    private function mentorshipBase(int $userId)
    {
        return DB::table('mentorship_sessions as ms')
            ->join('mentor_matches as mm','mm.id','=','ms.mentor_match_id')
            ->join('users as mentor','mentor.id','=','mm.mentor_user_id')
            ->where('mm.mentee_user_id',$userId)
            ->select(
                'ms.id','ms.mentor_match_id','ms.title','ms.agenda','ms.scheduled_at',
                'ms.duration_minutes','ms.meeting_link','ms.venue','ms.status',
                'ms.session_notes','ms.agreed_actions','ms.next_session_at','ms.updated_at',
                'ms.mentee_attended','ms.mentor_attended',
                'mentor.id as mentor_id','mentor.name as mentor_name'
            );
    }

    private function ensureParticipantOwnsCourse(Request $request, ?Course $course): void
    {
        abort_unless($course, 404, 'Course not found.');
        abort_unless($course->status === 'published', 404, 'Course not found.');

        abort_unless(
            Enrolment::active()->where('course_id',$course->id)
                ->where('user_id',$request->user()->id)
                ->exists(),
            403,
            'You are not enrolled in this course.'
        );
    }
}
