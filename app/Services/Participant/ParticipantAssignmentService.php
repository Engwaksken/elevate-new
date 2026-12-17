<?php

namespace App\Services\Participant;

use App\Exceptions\ParticipantRuleException;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentCohortDeadline;
use App\Models\AssignmentExtensionRequest;
use App\Models\Enrolment;
use App\Models\User;
use App\Services\Learning\LearningFileService;
use App\Services\UserNotificationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * Participant-facing assignment rules: effective due dates (with approved extensions),
 * overdue blocking with an offline grace window, submissions and extension requests.
 */
class ParticipantAssignmentService
{
    /** A queued offline submission made before the deadline is accepted if it reaches the server within this window. */
    public const OFFLINE_GRACE_HOURS = 72;

    /** Extensions may be requested once the assignment is overdue or due within this many hours. */
    public const EXTENSION_WINDOW_HOURS = 48;

    public const OVERDUE_MESSAGE = 'This assignment is past its due date. Request an extension from your instructor.';

    public function __construct(
        private readonly ParticipantLessonService $lessons,
        private readonly UserNotificationService $notifications,
        private readonly LearningFileService $files
    ) {
    }

    /**
     * Batch-load per-participant data for many assessments (no N+1).
     *
     * @return array{attempts: array<int,int>, latest_attempts: array<int,AssessmentAttempt>, latest: array<int,AssignmentExtensionRequest>, approved: array<int,AssignmentExtensionRequest>}
     */
    public function context(User $user, iterable $assessmentIds): array
    {
        $ids = collect($assessmentIds)->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            return ['attempts' => [], 'latest_attempts' => [], 'latest' => [], 'approved' => [], 'cohort_due' => []];
        }

        $attemptRows = AssessmentAttempt::query()
            ->where('user_id', $user->id)
            ->whereIn('assessment_id', $ids)
            ->orderByDesc('attempt_number')
            ->orderByDesc('id')
            ->get()
            ->groupBy('assessment_id');

        $attempts = [];
        $latestAttempts = [];

        foreach ($attemptRows as $assessmentId => $rows) {
            $attempts[(int) $assessmentId] = $rows->count();
            $latestAttempts[(int) $assessmentId] = $rows->first();
        }

        $requests = AssignmentExtensionRequest::query()
            ->where('user_id', $user->id)
            ->whereIn('assessment_id', $ids)
            ->orderByDesc('id')
            ->get()
            ->groupBy('assessment_id');

        $latest = [];
        $approved = [];

        foreach ($requests as $assessmentId => $rows) {
            $latest[(int) $assessmentId] = $rows->first();
            $approvedRow = $rows->firstWhere('status', AssignmentExtensionRequest::STATUS_APPROVED);
            if ($approvedRow) {
                $approved[(int) $assessmentId] = $approvedRow;
            }
        }

        return [
            'attempts' => $attempts,
            'latest_attempts' => $latestAttempts,
            'latest' => $latest,
            'approved' => $approved,
            'cohort_due' => $this->cohortDueDates($user, $ids),
        ];
    }

    /**
     * Due dates set for the participant's own cohort, keyed by assessment id.
     * Only counts a cohort the participant is enrolled with in that assessment's course.
     *
     * @return array<int, Carbon>
     */
    public function cohortDueDates(User $user, iterable $assessmentIds): array
    {
        return AssessmentCohortDeadline::query()
            ->whereIn('assessment_id', collect($assessmentIds)->all())
            ->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('assessments')
                ->join('enrolments', 'enrolments.course_id', '=', 'assessments.course_id')
                ->whereColumn('assessments.id', 'assessment_cohort_deadlines.assessment_id')
                ->whereColumn('enrolments.cohort_id', 'assessment_cohort_deadlines.cohort_id')
                ->where('enrolments.user_id', $user->id)
                ->where(fn ($s) => $s->whereNull('enrolments.status')->orWhereNotIn('enrolments.status', Enrolment::INACTIVE_STATUSES)))
            ->orderBy('due_at') // in two groups of the course: the later date
            ->get(['assessment_id', 'due_at'])
            ->mapWithKeys(fn ($row) => [(int) $row->assessment_id => $row->due_at])
            ->all();
    }

    /**
     * The participant's own due date before any extension: their cohort's
     * deadline when one is set, otherwise the course-wide due date.
     */
    public function baseDueAt(Assessment $assessment, array $context): ?Carbon
    {
        $cohortDue = $context['cohort_due'][$assessment->id] ?? null;

        return $cohortDue ? $cohortDue->copy() : $assessment->due_at?->copy();
    }

    /**
     * The deadline that applies to the participant: her group's or the course's date,
     * or her approved extension when that is later. An extension only ever adds time, so
     * an old one does not keep her out after the deadline is moved for everybody.
     */
    public function effectiveDueAt(Assessment $assessment, array $context): ?Carbon
    {
        $base = $this->baseDueAt($assessment, $context);
        $approved = ($context['approved'][$assessment->id] ?? null)?->approved_due_at;

        return $base && $approved && $approved->gt($base) ? $approved->copy() : $base;
    }

    /**
     * True while the participant's own deadline (group date and approved extension
     * included) has not passed, or when the assessment has no deadline.
     */
    public function isOpenFor(User $user, Assessment $assessment): bool
    {
        $due = $this->effectiveDueAt($assessment, $this->context($user, [$assessment->id]));

        return $due === null || $due->isFuture();
    }

    /**
     * Participant-specific fields for one assessment.
     */
    public function state(Assessment $assessment, array $context): array
    {
        $due = $this->effectiveDueAt($assessment, $context);
        $count = (int) ($context['attempts'][$assessment->id] ?? 0);
        $maxAttempts = max(1, (int) $assessment->max_attempts);
        $latest = $context['latest'][$assessment->id] ?? null;
        $isOverdue = $due !== null && $due->isPast();
        $attemptsLeft = max(0, $maxAttempts - $count);
        $attempt = $context['latest_attempts'][$assessment->id] ?? null;
        $isGraded = $attempt !== null && ($attempt->status === 'graded' || $attempt->graded_at !== null);

        return [
            'is_graded' => $isGraded,
            'latest_submission' => $attempt ? [
                'id' => $attempt->id,
                'attempt_number' => (int) $attempt->attempt_number,
                'status' => $attempt->status,
                'submitted_at' => $attempt->submitted_at?->toIso8601String(),
                'graded_at' => $attempt->graded_at?->toIso8601String(),
                'score' => $isGraded && $attempt->score !== null ? (float) $attempt->score : null,
                'percentage' => $isGraded && $attempt->percentage !== null ? (float) $attempt->percentage : null,
                'instructor_feedback' => $isGraded ? $attempt->getAttribute('instructor_feedback') : null,
                'submission_links' => $attempt->submission_links ?? [],
                'files' => $this->lessons->presentAttemptFiles($attempt),
            ] : null,
            'effective_due_at' => $due?->toIso8601String(),
            'is_overdue' => $isOverdue,
            'can_submit' => (bool) $assessment->is_published && ! $isOverdue && $attemptsLeft > 0,
            'submissions_count' => $count,
            'attempts_remaining' => $attemptsLeft,
            'extension_request' => $latest?->toApiArray(),
            'can_request_extension' => (bool) $assessment->is_published
                && ! ($latest && $latest->isPending())
                && $attemptsLeft > 0
                && $due !== null
                && $due->lte(now()->addHours(self::EXTENSION_WINDOW_HOURS)),
        ];
    }

    /**
     * Assessment payload for the mobile app (presentAssessment + participant state).
     */
    public function present(Assessment $assessment, array $context): array
    {
        $data = $this->lessons->presentAssessment($assessment) + $this->state($assessment, $context);

        // The app treats due_at as the participant's original due date (before an
        // extension), so it carries their cohort's deadline when there is one.
        $data['course_due_at'] = $assessment->due_at?->toJSON();
        // Who it is for: the whole course, or the participant's own group.
        $data['cohort_id'] = $assessment->cohort_id ? (int) $assessment->cohort_id : null;
        $data['for_label'] = $assessment->audienceLabel();
        if ($cohortDue = $context['cohort_due'][$assessment->id] ?? null) {
            $data['due_at'] = $cohortDue->toJSON();
        }

        return $data;
    }

    public function presentMany(Collection $assessments, User $user): Collection
    {
        $context = $this->context($user, $assessments->pluck('id'));

        return $assessments->map(fn (Assessment $assessment) => $this->present($assessment, $context))->values();
    }

    /**
     * Create a submission (shared by POST /assignments/{id}/submit and the offline-actions queue).
     * $file accepts one upload or a list of uploads (multi-file submissions).
     *
     * @param  UploadedFile|array<int,UploadedFile>|null  $file
     * @param  array<int,string>  $links
     * @return array{attempt: AssessmentAttempt, duplicate: bool}
     */
    public function submit(
        User $user,
        Assessment $assessment,
        ?string $text,
        UploadedFile|array|null $file,
        ?string $clientSubmissionId,
        ?Carbon $clientCreatedAt = null,
        array $links = []
    ): array {
        if ($clientSubmissionId) {
            $duplicate = AssessmentAttempt::where('client_submission_id', $clientSubmissionId)
                ->where('user_id', $user->id)
                ->first();

            if ($duplicate) {
                return ['attempt' => $duplicate, 'duplicate' => true];
            }
        }

        $context = $this->context($user, [$assessment->id]);
        $existingAttempts = (int) ($context['attempts'][$assessment->id] ?? 0);

        if ($existingAttempts >= (int) $assessment->max_attempts) {
            throw new ParticipantRuleException('Maximum attempts reached.', 'max_attempts_reached');
        }

        $this->ensureNotOverdue($assessment, $context, $clientSubmissionId ? $clientCreatedAt : null);

        $uploads = array_values(array_filter(
            $file instanceof UploadedFile ? [$file] : (array) $file,
            fn ($upload) => $upload instanceof UploadedFile
        ));

        // Covers every path, including queued text-only offline submissions.
        $links = array_values(array_unique(array_filter(array_map('trim', $links))));
        foreach ($links as $link) {
            $scheme = strtolower((string) parse_url($link, PHP_URL_SCHEME));
            if (! filter_var($link, FILTER_VALIDATE_URL) || ! in_array($scheme, ['http', 'https'], true)) {
                throw new ParticipantRuleException('Submission links must be valid http:// or https:// web addresses.', 'invalid_submission_link');
            }
        }
        if ($assessment->requiresAttachment() && $uploads === [] && (! $assessment->allow_link_submissions || $links === [])) {
            throw new ParticipantRuleException(
                'Submit at least one file or web link.',
                'attachment_required'
            );
        }
        if ($links !== [] && ! $assessment->allow_link_submissions) {
            throw new ParticipantRuleException('This assignment does not accept link submissions.', 'links_not_allowed');
        }

        $attempt = AssessmentAttempt::create([
            'assessment_id' => $assessment->id,
            'user_id' => $user->id,
            'attempt_number' => $existingAttempts + 1,
            'client_submission_id' => $clientSubmissionId,
            'submission_text' => $text,
            'submission_links' => $links ?: null,
            'status' => 'submitted',
            'started_at' => now(),
            'submitted_at' => now(),
        ]);

        $this->files->storeSubmissionFiles($attempt, $uploads);
        $attempt->load('files');

        return ['attempt' => $attempt, 'duplicate' => false];
    }

    /**
     * Block submissions after the effective due date, except queued offline submissions that
     * were made before it and arrive within the grace window.
     */
    public function ensureNotOverdue(Assessment $assessment, array $context, ?Carbon $clientCreatedAt): void
    {
        $due = $this->effectiveDueAt($assessment, $context);

        if ($due === null || ! $due->isPast()) {
            return;
        }

        if ($clientCreatedAt !== null
            && $clientCreatedAt->lte($due)
            && $clientCreatedAt->lte(now()->addMinutes(5))
            && $clientCreatedAt->gte(now()->subHours(self::OFFLINE_GRACE_HOURS))
        ) {
            return;
        }

        throw new ParticipantRuleException(self::OVERDUE_MESSAGE, 'overdue');
    }

    public function createExtensionRequest(User $user, Assessment $assessment, string $reason, ?Carbon $requestedDueAt): AssignmentExtensionRequest
    {
        $context = $this->context($user, [$assessment->id]);
        $latest = $context['latest'][$assessment->id] ?? null;

        if ($latest && $latest->isPending()) {
            throw new ParticipantRuleException('You already have a pending extension request for this assignment.', 'extension_pending');
        }

        if ((int) ($context['attempts'][$assessment->id] ?? 0) >= (int) $assessment->max_attempts) {
            throw new ParticipantRuleException('Maximum attempts reached.', 'max_attempts_reached');
        }

        $due = $this->effectiveDueAt($assessment, $context);

        if ($due === null || $due->gt(now()->addHours(self::EXTENSION_WINDOW_HOURS))) {
            throw new ParticipantRuleException(
                'Extensions can only be requested for assignments that are overdue or due within 48 hours.',
                'extension_not_needed'
            );
        }

        $request = AssignmentExtensionRequest::create([
            'assessment_id' => $assessment->id,
            'user_id' => $user->id,
            'reason' => $reason,
            'requested_due_at' => $requestedDueAt,
            'status' => AssignmentExtensionRequest::STATUS_PENDING,
        ]);

        $assessment->loadMissing('course');
        $actionUrl = Route::has('instructor.courses.manage') && $assessment->course
            ? route('instructor.courses.manage', ['course' => $assessment->course, 'tab' => 'extensions'])
            : null;

        // A stale/invalid course_instructors pivot can contain participant IDs.
        // Never expose instructor workflow notifications to non-staff accounts.
        // Only the instructors who work with this participant (a branch instructor
        // hears about their own branch's participants).
        $instructors = $assessment->course
            ? app(\App\Services\Learning\InstructorScope::class)->instructorsFor($assessment->course, (int) $user->id)
                ->filter(fn ($instructor) => $instructor->user_type === 'staff')
            : collect();

        foreach ($instructors as $instructor) {
            $this->notifications->send(
                $instructor,
                'assignment_extension_requested',
                'Extension requested: '.$assessment->title,
                $user->name.' asked for more time on "'.$assessment->title.'".',
                $actionUrl,
                $this->notificationData($request, $assessment)
            );
        }

        return $request;
    }

    public function approve(AssignmentExtensionRequest $request, User $reviewer, Carbon $dueAt, ?string $note): AssignmentExtensionRequest
    {
        $request->update([
            'status' => AssignmentExtensionRequest::STATUS_APPROVED,
            'approved_due_at' => $dueAt,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'reviewer_note' => $note,
        ]);

        $assessment = $request->assessment()->first();
        $this->notifyParticipant(
            $request,
            $assessment,
            'assignment_extension_approved',
            'Extension approved: '.$assessment->title,
            'Your new due date is '.$dueAt->format('d M Y H:i').'.'.($note ? ' Note: '.$note : '')
        );

        return $request->refresh();
    }

    public function reject(AssignmentExtensionRequest $request, User $reviewer, ?string $note): AssignmentExtensionRequest
    {
        $request->update([
            'status' => AssignmentExtensionRequest::STATUS_REJECTED,
            'approved_due_at' => null,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'reviewer_note' => $note,
        ]);

        $assessment = $request->assessment()->first();
        $this->notifyParticipant(
            $request,
            $assessment,
            'assignment_extension_rejected',
            'Extension not approved: '.$assessment->title,
            'Your extension request was not approved.'.($note ? ' Note: '.$note : '')
        );

        return $request->refresh();
    }

    private function notifyParticipant(AssignmentExtensionRequest $request, Assessment $assessment, string $type, string $title, string $message): void
    {
        $participant = $request->user()->first();

        if ($participant) {
            // The mobile app routes these by type; the link is for the web bell.
            $actionUrl = Route::has('learning.assessment.show') ? route('learning.assessment.show', $assessment) : null;
            $this->notifications->send($participant, $type, $title, $message, $actionUrl, $this->notificationData($request, $assessment));
        }
    }

    private function notificationData(AssignmentExtensionRequest $request, Assessment $assessment): array
    {
        return [
            'assessment_id' => $assessment->id,
            'course_id' => $assessment->course_id,
            'extension_request_id' => $request->id,
            'approved_due_at' => $request->approved_due_at?->toIso8601String(),
        ];
    }
}
