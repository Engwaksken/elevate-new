<?php

namespace App\Support;

use App\Models\Cohort;
use App\Models\Course;
use App\Models\Enrolment;
use App\Models\Event;
use App\Models\Project;
use Illuminate\Validation\ValidationException;

/** Which programme and project a course, enrolment or event belongs to: [programme ID, project ID]. */
final class ProgrammeScope
{
    /** A participant's cohort decides first, because one course can run under several projects. */
    public static function forCourse(?int $courseId, ?int $userId = null): array
    {
        $course = $courseId ? Course::withTrashed()->find($courseId) : null;
        $cohortId = $courseId && $userId
            ? Enrolment::where('course_id', $courseId)->where('user_id', $userId)->value('cohort_id')
            : null;

        return self::combine($cohortId ? Cohort::find($cohortId) : null, $course);
    }

    /** The event's own choice, else its cohort's, else its course's. */
    public static function forEvent(?Event $event): array
    {
        if (! $event) {
            return [null, null];
        }
        if ($event->programme_id || $event->project_id) {
            return self::pair($event->programme_id, $event->project_id);
        }

        return self::combine(
            $event->cohort_id ? Cohort::find($event->cohort_id) : null,
            $event->course_id ? Course::withTrashed()->find($event->course_id) : null,
        );
    }

    /**
     * Checks a programme and project chosen on a form. A project brings its own
     * programme; a project of another programme is refused.
     */
    public static function fromForm(mixed $programmeId, mixed $projectId): array
    {
        [$programme, $project] = self::pair($programmeId ? (int) $programmeId : null, $projectId ? (int) $projectId : null);
        if ($programmeId && $project && $programme !== (int) $programmeId) {
            throw ValidationException::withMessages(['project_id' => 'This project belongs to a different programme.']);
        }

        return ['programme_id' => $programme, 'project_id' => $project];
    }

    private static function combine(?Cohort $cohort, ?Course $course): array
    {
        [$courseProgramme, $courseProject] = self::pair($course?->programme_id, $course?->project_id);
        [$programme, $project] = self::pair($cohort?->programme_id, $cohort?->project_id);
        if (! $programme && ! $project) {
            return [$courseProgramme, $courseProject];
        }

        // The cohort names only the programme: the course's project counts if it is part of it.
        return [$programme, $project ?? ($courseProgramme === $programme ? $courseProject : null)];
    }

    private static function pair(?int $programmeId, ?int $projectId): array
    {
        $owner = $projectId ? Project::whereKey($projectId)->value('programme_id') : null;

        return [$owner ? (int) $owner : $programmeId, $projectId];
    }
}
