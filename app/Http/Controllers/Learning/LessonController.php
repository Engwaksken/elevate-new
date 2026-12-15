<?php

namespace App\Http\Controllers\Learning;

use App\Http\Controllers\Controller;
use App\Models\Enrolment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Services\CertificateService;
use App\Services\CourseProgressService;
use App\Services\Learning\ModuleAccessService;
use App\Services\Participant\ParticipantLessonService;
use Illuminate\Http\Request;

class LessonController extends Controller
{
    public function recordReadingTime(
        Request $request,
        Lesson $lesson,
        ParticipantLessonService $progress,
        ModuleAccessService $accessService
    ) {
        $data = $request->validate(['seconds' => ['required', 'integer', 'min:1', 'max:300']]);
        $lesson->load('module.course');
        $course = $lesson->module->course;

        abort_unless(
            $lesson->is_published && $lesson->module->is_published && $course->status === 'published',
            404
        );
        abort_unless(Enrolment::active()->where('course_id', $course->id)->where('user_id', auth()->id())->exists(), 403);
        abort_unless($lesson->isVisibleTo(auth()->user()), 404);
        abort_unless($accessService->canAccessLesson($lesson, auth()->user()), 403, 'This module is locked.');

        $result = $progress->saveProgress(auth()->user(), $lesson, null, (int) $data['seconds']);

        return response()->json([
            'lesson_id' => $lesson->id,
            'time_spent_seconds' => $result['time_spent_seconds'],
            'time_spent_seconds_added' => $result['time_spent_seconds_added'],
        ]);
    }

    public function show(Lesson $lesson, ModuleAccessService $accessService)
    {
        $lesson->load('module.course');
        $course=$lesson->module->course;

        abort_unless(
            $lesson->is_published && $lesson->module->is_published && $course->status==='published',
            404
        );

        abort_unless(
            Enrolment::active()->where('course_id',$course->id)
                ->where('user_id',auth()->id())
                ->exists(),
            403
        );

        // Another group's or another branch's lesson is not hers: not found, rather than "locked".
        abort_unless($lesson->isVisibleTo(auth()->user()), 404);

        abort_unless(
            $accessService->canAccessLesson($lesson,auth()->user()),
            403,
            'This module is locked. Complete the previous module or wait for your instructor to release it.'
        );

        $progress=LessonProgress::firstOrNew([
            'lesson_id'=>$lesson->id,
            'user_id'=>auth()->id(),
        ]);

        if(!$progress->first_opened_at){
            $progress->first_opened_at=now();
        }

        $progress->last_opened_at=now();
        $progress->save();

        $files=app(\App\Services\Learning\LearningFileService::class)->lessonFiles($lesson);

        return view('learning.lessons.show',compact('lesson','course','files'));
    }

    public function complete(
        Lesson $lesson,
        CourseProgressService $progressService,
        CertificateService $certificateService,
        ModuleAccessService $accessService
    ) {
        $lesson->load('module.course');
        $course=$lesson->module->course;

        abort_unless(
            $lesson->is_published && $lesson->module->is_published && $course->status==='published',
            404
        );

        abort_unless(
            Enrolment::active()->where('course_id',$course->id)
                ->where('user_id',auth()->id())
                ->exists(),
            403
        );

        // Another group's or another branch's lesson is not hers: not found, rather than "locked".
        abort_unless($lesson->isVisibleTo(auth()->user()), 404);

        abort_unless(
            $accessService->canAccessLesson($lesson,auth()->user()),
            403,
            'This module is locked.'
        );

        LessonProgress::updateOrCreate(
            ['lesson_id'=>$lesson->id,'user_id'=>auth()->id()],
            [
                'first_opened_at'=>now(),
                'last_opened_at'=>now(),
                'completed_at'=>now(),
            ]
        );

        $enrolment=$progressService->recalculate($course,auth()->user());
        $certificateService->issueIfEligible($course,auth()->user());

        return back()->with('success',"Lesson completed. Progress: {$enrolment->progress_percent}%");
    }
}
