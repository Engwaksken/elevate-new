<?php

namespace App\Services\Learning;

use App\Models\Assessment;
use App\Models\Enrolment;
use App\Models\User;

/**
 * Whether a participant may open an assessment: it is published, in a published
 * course they are actively enrolled in, for the whole course or their cohort, and
 * its module (if any) is published and unlocked for them. A course's entry
 * assessment may also be taken before enrolment.
 */
class AssessmentAccess
{
    public function __construct(private ModuleAccessService $modules) {}

    public function canOpen(User $user, Assessment $assessment, bool $allowEntry = true): bool
    {
        $assessment->loadMissing('course', 'module');
        $course = $assessment->course;
        if (! $assessment->is_published || ! $course || $course->status !== 'published') {
            return false;
        }

        $enrolment = Enrolment::activeFor($user->id, (int) $assessment->course_id);
        if (! $enrolment) {
            return $allowEntry && (int) $course->entry_assessment_id === (int) $assessment->id;
        }

        if ($assessment->cohort_id && (int) $assessment->cohort_id !== (int) $enrolment->cohort_id) {
            return false;
        }

        // Set by an instructor of her branch (or by staff with no branch).
        if (! \App\Support\LearningBranches::reaches($assessment->created_by ? (int) $assessment->created_by : null,
            \App\Support\LearningBranches::forParticipant((int) $user->id, $enrolment->cohort_id ? (int) $enrolment->cohort_id : null))) {
            return false;
        }

        if ($assessment->course_module_id) {
            $module = $assessment->module;
            if (! $module || ! $module->is_published || ! $this->modules->canAccess($module, $user)) {
                return false;
            }
        }

        return true;
    }

    /** Abort with 404 when the participant may not open the assessment. */
    public function authorize(User $user, Assessment $assessment, bool $allowEntry = true): void
    {
        abort_unless($this->canOpen($user, $assessment, $allowEntry), 404, 'Assessment not found.');
    }
}
