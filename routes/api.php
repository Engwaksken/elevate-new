<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\JobController;
use App\Http\Controllers\Api\V1\LibraryController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\ItSupportTicketController;
use App\Http\Controllers\Api\V1\Participant\AuthController as ParticipantAuthController;
use App\Http\Controllers\Api\V1\Participant\LessonController as ParticipantLessonController;
use App\Http\Controllers\Api\V1\Participant\LibraryController as ParticipantLibraryController;
use App\Http\Controllers\Api\V1\Participant\ParticipantController;
use App\Http\Controllers\Api\V1\Participant\ProfileController as ParticipantProfileController;
use App\Http\Controllers\Api\V1\Participant\ProgressController as ParticipantProgressController;
use App\Http\Controllers\Api\V1\Participant\SupportController as ParticipantSupportController;
use App\Http\Middleware\EnsureParticipantApi;

// ElevateHer360 consolidated API routes.

Route::prefix('v1')->group(function () {
    Route::get('/courses',[CourseController::class,'index']);
    Route::get('/courses/{course}',[CourseController::class,'show']);
    Route::get('/jobs',[JobController::class,'index']);
    Route::get('/library',[LibraryController::class,'index'])->middleware('auth:sanctum');

    Route::prefix('it-support')->name('api.v1.it-support.')->middleware('auth:sanctum')->group(function () {
        Route::get('/reports/volume', [ItSupportTicketController::class, 'volumeReport'])->name('reports.volume');
        Route::get('/tickets', [ItSupportTicketController::class, 'index'])->name('tickets.index');
        Route::post('/tickets', [ItSupportTicketController::class, 'store'])
            ->middleware('throttle:10,1,support-tickets')->name('tickets.store');
        Route::get('/tickets/{ticket}', [ItSupportTicketController::class, 'show'])->name('tickets.show');
        Route::patch('/tickets/{ticket}/status', [ItSupportTicketController::class, 'status'])->name('tickets.status');
        Route::patch('/tickets/{ticket}/assignee', [ItSupportTicketController::class, 'assignee'])->name('tickets.assignee');
    });

    // One sign-in for the mobile app: participants, staff, mentors and employers.
    Route::post('/auth/login',[\App\Http\Controllers\Api\V1\AuthController::class,'login'])
        ->middleware('throttle:10,1');
    Route::post('/auth/logout',[\App\Http\Controllers\Api\V1\AuthController::class,'logout'])
        ->middleware('auth:sanctum');

    // Guide links an administrator added for the sign-in pages (public, like those pages).
    Route::get('/login-guides', fn () => response()->json([
        'guides' => collect(\App\Support\LoginGuides::AUDIENCES)->map(fn ($label, $audience) => [
            'audience' => $audience,
            'label' => $label,
            'links' => \App\Support\LoginGuides::for($audience),
        ])->filter(fn ($group) => $group['links'] !== [])->values(),
    ]))->middleware('throttle:60,1');

    // The mobile workspace for staff, mentors and employers.
    Route::prefix('workspace')
        ->middleware(['auth:sanctum', \App\Http\Middleware\EnsureWorkspaceApi::class])
        ->group(function () {
            $home = \App\Http\Controllers\Api\V1\Workspace\HomeController::class;
            Route::get('/home', [$home, 'home']);
            Route::get('/notifications', [$home, 'notifications']);
            Route::put('/notifications/read-all', [$home, 'markAllRead']);
            Route::put('/notifications/read-selected', [$home, 'markSelectedRead']);
            Route::put('/notifications/{notification}/read', [$home, 'markRead'])->whereNumber('notification');
            Route::post('/device-token', [$home, 'deviceToken']);
            Route::delete('/device-token', [$home, 'removeDeviceToken']);
            Route::put('/password', [$home, 'changePassword'])->middleware('throttle:6,1');
            Route::post('/web-link', [$home, 'webLink'])->middleware('throttle:30,1');

            Route::middleware(\App\Http\Middleware\EnsureWorkspaceApi::class.':staff')->group(function () {
                $tasks = \App\Http\Controllers\Api\V1\Workspace\TaskController::class;
                Route::get('/tasks', [$tasks, 'index']);
                Route::post('/tasks', [$tasks, 'store']);
                Route::put('/tasks/{task}', [$tasks, 'update']);
                Route::post('/tasks/{task}/move', [$tasks, 'move']);

                $kpis = \App\Http\Controllers\Api\V1\Workspace\KpiController::class;
                Route::get('/kpis', [$kpis, 'index']);
                Route::post('/kpis', [$kpis, 'store']);
                Route::post('/kpis/submit', [$kpis, 'submit']);
                Route::post('/kpis/review/{employee}', [$kpis, 'review'])->whereNumber('employee');
                Route::put('/kpis/{kpi}', [$kpis, 'update'])->whereNumber('kpi');
                Route::delete('/kpis/{kpi}', [$kpis, 'destroy'])->whereNumber('kpi');
                // Supervisors (their team), HR and administrators (all staff) set KPIs for others.
                Route::get('/staff-kpis', [$kpis, 'staff']);
                Route::get('/staff-kpis/{employee}', [$kpis, 'staffShow'])->whereNumber('employee');
                Route::post('/staff-kpis/{employee}', [$kpis, 'staffStore'])->whereNumber('employee');
                Route::put('/staff-kpis/kpi/{kpi}', [$kpis, 'staffUpdate'])->whereNumber('kpi');
                Route::delete('/staff-kpis/kpi/{kpi}', [$kpis, 'staffDestroy'])->whereNumber('kpi');

                $weekly = \App\Http\Controllers\Api\V1\Workspace\WeeklyReportController::class;
                Route::get('/weekly-reports', [$weekly, 'index']);
                // POST: a file can only be uploaded this way.
                Route::post('/weekly-reports', [$weekly, 'save'])->middleware('throttle:60,1');
                Route::post('/weekly-reports/submit', [$weekly, 'submit'])->middleware('throttle:20,1');
                Route::get('/weekly-reports/team', [$weekly, 'team']);
                Route::get('/weekly-reports/{report}', [$weekly, 'show'])->whereNumber('report');
                Route::post('/weekly-reports/{report}/withdraw', [$weekly, 'withdraw'])->whereNumber('report');
                Route::post('/weekly-reports/{report}/review', [$weekly, 'review'])->whereNumber('report');

                Route::get('/org-chart', \App\Http\Controllers\Api\V1\Workspace\OrgChartController::class);

                $leave = \App\Http\Controllers\Api\V1\Workspace\LeaveController::class;
                Route::get('/leave', [$leave, 'index']);
                Route::get('/leave-calendar', [$leave, 'calendar']);
                Route::post('/leave', [$leave, 'store'])->middleware('throttle:20,1');
                Route::post('/leave/{leave}/withdraw', [$leave, 'withdraw']);
                Route::get('/approvals/leave', [$leave, 'approvals']);
                Route::post('/approvals/leave/{leave}/approve', [$leave, 'approve']);
                Route::post('/approvals/leave/{leave}/reject', [$leave, 'reject']);

                $items = \App\Http\Controllers\Api\V1\Workspace\StaffItemsController::class;
                Route::get('/exit-clearances', [$items, 'clearances']);
                Route::post('/exit-clearances/{clearance}/sign', [$items, 'signClearance']);
                Route::post('/exit-clearances/{clearance}/flag', [$items, 'flagClearance']);
                Route::get('/complaints', [$items, 'complaints']);
                Route::post('/complaints', [$items, 'storeComplaint'])->middleware('throttle:10,1');
                Route::get('/signatures', [$items, 'signatures']);

                $meal = \App\Http\Controllers\Api\V1\Workspace\MealController::class;
                Route::get('/meal', [$meal, 'dashboard']);
                Route::get('/learning', [$meal, 'learning']);
                Route::get('/meal/reports', [$meal, 'reports']);
                Route::post('/meal/reports', [$meal, 'generate'])->middleware('throttle:20,1');
                Route::get('/meal/reports/{report}', [$meal, 'report'])->whereNumber('report');
                Route::post('/meal/reports/{report}/approve', [$meal, 'approve'])->whereNumber('report');
                Route::get('/meal/stories', [$meal, 'stories']);
                Route::post('/meal/stories', [$meal, 'storeStory'])->middleware('throttle:20,1');
                Route::post('/meal/stories/{story}/review', [$meal, 'reviewStory'])->whereNumber('story');
            });

            Route::middleware(\App\Http\Middleware\EnsureWorkspaceApi::class.':mentor')->group(function () {
                $mentor = \App\Http\Controllers\Api\V1\Workspace\MentorController::class;
                Route::get('/mentoring', [$mentor, 'index']);
                Route::post('/mentoring/matches/{match}/sessions', [$mentor, 'storeSession']);
                Route::post('/mentoring/sessions/{session}/complete', [$mentor, 'completeSession']);
            });

            Route::middleware(\App\Http\Middleware\EnsureWorkspaceApi::class.':employer')->group(function () {
                $employer = \App\Http\Controllers\Api\V1\Workspace\EmployerController::class;
                Route::get('/employer/jobs', [$employer, 'jobs']);
                Route::get('/employer/applications', [$employer, 'applications']);
                Route::put('/employer/applications/{application}/status', [$employer, 'updateStatus']);
            });
        });

    Route::post('/participant/login',[ParticipantAuthController::class,'login'])
        ->middleware('throttle:10,1');

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me',MeController::class);

        Route::prefix('participant')
            ->middleware(EnsureParticipantApi::class)
            ->group(function () {
                Route::post('/logout',[ParticipantAuthController::class,'logout']);
                Route::get('/account/deletion-request',[\App\Http\Controllers\Api\V1\Participant\AccountDeletionController::class,'show']);
                Route::post('/account/deletion-request',[\App\Http\Controllers\Api\V1\Participant\AccountDeletionController::class,'store'])->middleware('throttle:5,1');
                Route::get('/me',[ParticipantController::class,'me']);
                Route::post('/email/verification-notification',[ParticipantAuthController::class,'resendVerification'])
                    ->middleware('throttle:6,1,verify-send')->name('api.participant.email.verification');
                Route::get('/dashboard',[ParticipantController::class,'dashboard']);
                Route::get('/support',[ParticipantSupportController::class,'show']);
                Route::get('/career/documents', [\App\Http\Controllers\Api\V1\Participant\CareerDocumentController::class, 'index']);
                Route::prefix('career/uploads')->where(['type' => 'resume|cover-letter', 'id' => '[0-9]+'])->group(function () {
                    Route::post('/{type}', [\App\Http\Controllers\Api\V1\Participant\CareerUploadController::class, 'store'])->middleware('throttle:10,1');
                    Route::get('/{type}/{id}', [\App\Http\Controllers\Api\V1\Participant\CareerUploadController::class, 'show']);
                    Route::post('/{type}/{id}/import', [\App\Http\Controllers\Api\V1\Participant\CareerUploadController::class, 'import']);
                    Route::post('/{type}/{id}/retry', [\App\Http\Controllers\Api\V1\Participant\CareerUploadController::class, 'retry'])->middleware('throttle:5,1');
                    Route::get('/{type}/{id}/original', [\App\Http\Controllers\Api\V1\Participant\CareerUploadController::class, 'original']);
                    Route::delete('/{type}/{id}', [\App\Http\Controllers\Api\V1\Participant\CareerUploadController::class, 'destroy']);
                });
                Route::post('/career/documents/{type}/{id}/ai', [\App\Http\Controllers\Api\V1\Participant\CareerAiController::class, 'assist'])
                    ->where('type', 'resume|cover-letter')->whereNumber('id')->middleware('throttle:10,1');
                Route::post('/career/resumes', [\App\Http\Controllers\Api\V1\Participant\CareerDocumentController::class, 'storeResume']);
                Route::post('/career/resumes/{resume}/portfolio-files', [\App\Http\Controllers\Career\ResumePortfolioController::class, 'store']);
                Route::get('/career/resumes/{resume}/portfolio-files/{file}', [\App\Http\Controllers\Career\ResumePortfolioController::class, 'download']);
                Route::delete('/career/resumes/{resume}/portfolio-files/{file}', [\App\Http\Controllers\Career\ResumePortfolioController::class, 'destroy']);
                Route::put('/career/resumes/{resume}', [\App\Http\Controllers\Api\V1\Participant\CareerDocumentController::class, 'updateResume']);
                Route::delete('/career/resumes/{resume}', [\App\Http\Controllers\Api\V1\Participant\CareerDocumentController::class, 'destroyResume']);
                Route::get('/career/resumes/{resume}/download', [\App\Http\Controllers\Api\V1\Participant\CareerDocumentController::class, 'downloadResume']);
                Route::post('/career/cover-letters', [\App\Http\Controllers\Api\V1\Participant\CareerDocumentController::class, 'storeLetter']);
                Route::put('/career/cover-letters/{letter}', [\App\Http\Controllers\Api\V1\Participant\CareerDocumentController::class, 'updateLetter']);
                Route::delete('/career/cover-letters/{letter}', [\App\Http\Controllers\Api\V1\Participant\CareerDocumentController::class, 'destroyLetter']);
                Route::get('/career/cover-letters/{letter}/download', [\App\Http\Controllers\Api\V1\Participant\CareerDocumentController::class, 'downloadLetter']);
                Route::post('/career/documents/{type}/{id}/share', [\App\Http\Controllers\Career\DocumentShareController::class, 'share'])->where('type', 'resume|cover-letter')->whereNumber('id');

                Route::prefix('library')->group(function () {
                    Route::get('/', [ParticipantLibraryController::class, 'index']);
                    Route::get('/mine', [ParticipantLibraryController::class, 'mine']);
                    Route::get('/{resource}', [ParticipantLibraryController::class, 'show'])->whereNumber('resource');
                    Route::get('/{resource}/cover', [ParticipantLibraryController::class, 'cover'])->whereNumber('resource');
                    Route::get('/{resource}/file', [ParticipantLibraryController::class, 'file'])->whereNumber('resource')->middleware('throttle:30,1');
                    Route::post('/{resource}/progress', [ParticipantLibraryController::class, 'progress'])->whereNumber('resource')->middleware('throttle:120,1');
                    Route::post('/{resource}/bookmark', [ParticipantLibraryController::class, 'bookmark'])->whereNumber('resource');
                    Route::post('/{resource}/request-download', [ParticipantLibraryController::class, 'requestDownload'])->whereNumber('resource')->middleware('throttle:10,1');
                });

                Route::get('/courses',[ParticipantController::class,'courses']);
                Route::get('/certificates',[\App\Http\Controllers\Learning\ParticipantCertificateController::class, 'index']);
                Route::prefix('certificates')->where(['type'=>'course|event','id'=>'[0-9]+'])->group(function () {
                    Route::get('/{type}/{id}/preview', [\App\Http\Controllers\Learning\ParticipantCertificateController::class, 'preview']);
                    Route::get('/{type}/{id}/download', [\App\Http\Controllers\Learning\ParticipantCertificateController::class, 'download']);
                    Route::post('/{type}/{id}/share', [\App\Http\Controllers\Learning\ParticipantCertificateController::class, 'share']);
                });
                Route::get('/courses/{course}',[ParticipantController::class,'course']);

                Route::get('/assignments',[ParticipantController::class,'assignments']);
                Route::post('/assignments/{assessment}/submit',[ParticipantController::class,'submitAssignment']);
                Route::post('/assignments/{assessment}/extension-requests',[ParticipantController::class,'requestExtension'])
                    ->name('api.participant.assignments.extension-requests.store');

                Route::get('/mentorship',[ParticipantController::class,'mentorship']);
                Route::post('/mentorship/sessions/{session}/attendance',[ParticipantController::class,'confirmMentorshipAttendance'])
                    ->whereNumber('session')
                    ->name('api.participant.mentorship.sessions.attendance');
                Route::post('/mentorship/assistant',[App\Http\Controllers\Api\V1\Participant\MentorshipAssistantController::class,'message'])
                    ->middleware('throttle:20,1')->name('api.participant.mentorship.assistant');
                // AI career mentor history, saved answers and approved steps (same logic as the website).
                Route::prefix('mentorship/assistant')->group(function () {
                    $mentor = \App\Http\Controllers\Mentorship\MentorshipAssistantController::class;
                    Route::get('/', [$mentor, 'history']);
                    Route::get('/plan', [$mentor, 'plan']);
                    Route::get('/saved', [$mentor, 'saved']);
                    Route::patch('/messages/{message}/save', [$mentor, 'toggleSave'])->whereNumber('message');
                    Route::delete('/history', [$mentor, 'clearHistory']);
                    Route::post('/actions/{action}/approve', [$mentor, 'approveAction'])->whereNumber('action');
                    Route::post('/actions/{action}/dismiss', [$mentor, 'dismissAction'])->whereNumber('action');
                    Route::post('/actions/{action}/complete', [$mentor, 'toggleComplete'])->whereNumber('action');
                });

                Route::prefix('appointments')
                    ->controller(\App\Http\Controllers\Api\V1\Participant\AppointmentController::class)
                    ->name('api.participant.appointments.')
                    ->group(function () {
                        Route::get('/', 'index')->name('index');
                        Route::get('/options', 'options')->name('options');
                        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
                        Route::get('/{appointment}', 'show')->whereNumber('appointment')->name('show');
                        Route::post('/{appointment}/accept-proposal', 'acceptProposal')->whereNumber('appointment')->name('accept-proposal');
                        Route::post('/{appointment}/decline-proposal', 'declineProposal')->whereNumber('appointment')->name('decline-proposal');
                        Route::post('/{appointment}/cancel', 'cancel')->whereNumber('appointment')->name('cancel');
                    });

                Route::get('/goals',[App\Http\Controllers\Api\V1\Participant\GoalController::class,'index'])->name('api.participant.goals.index');
                Route::post('/goals',[App\Http\Controllers\Api\V1\Participant\GoalController::class,'store'])->name('api.participant.goals.store');
                Route::put('/goals/{goal}',[App\Http\Controllers\Api\V1\Participant\GoalController::class,'update'])->whereNumber('goal')->name('api.participant.goals.update');
                Route::put('/goals/{goal}/progress',[App\Http\Controllers\Api\V1\Participant\GoalController::class,'progress'])->whereNumber('goal')->name('api.participant.goals.progress');
                Route::delete('/goals/{goal}',[App\Http\Controllers\Api\V1\Participant\GoalController::class,'destroy'])->whereNumber('goal')->name('api.participant.goals.destroy');

                Route::get('/profile',[ParticipantProfileController::class,'show'])->name('api.participant.profile.show');
                Route::put('/profile',[ParticipantProfileController::class,'update'])->name('api.participant.profile.update');
                Route::put('/profile/password',[ParticipantProfileController::class,'updatePassword'])
                    ->middleware('throttle:10,1')
                    ->name('api.participant.profile.password');
                Route::get('/profile/photo',[ParticipantProfileController::class,'photo'])->name('api.participant.profile.photo');
                Route::post('/profile/photo',[ParticipantProfileController::class,'uploadPhoto'])->name('api.participant.profile.photo.store');
                Route::delete('/profile/photo',[ParticipantProfileController::class,'deletePhoto'])->name('api.participant.profile.photo.destroy');

                Route::get('/progress',[ParticipantProgressController::class,'show'])->name('api.participant.progress');

                Route::get('/jobs',[ParticipantController::class,'jobs']);
                Route::post('/jobs/{job}/save',[ParticipantController::class,'saveJob']);
                Route::delete('/jobs/{job}/save',[ParticipantController::class,'unsaveJob']);

                Route::get('/events',[ParticipantController::class,'events']);
                Route::get('/announcements',[ParticipantController::class,'announcements']);

                Route::get('/notifications',[ParticipantController::class,'notifications']);
                Route::put('/notifications/{notification}/read',[ParticipantController::class,'markNotificationRead']);

                Route::get('/lessons/{lesson}',[ParticipantLessonController::class,'show'])
                    ->middleware('goal.set')->name('api.participant.lessons.show');
                Route::get('/lessons/{lesson}/download',[ParticipantLessonController::class,'download'])
                    ->middleware('goal.set')->name('api.participant.lessons.download');
                Route::get('/lessons/{lesson}/files/{file}/download',[ParticipantLessonController::class,'downloadFile'])
                    ->middleware('goal.set')->name('api.participant.lessons.files.download');
                Route::match(['put','post'],'/lessons/{lesson}/progress',[ParticipantLessonController::class,'progress'])
                    ->middleware('goal.set')->name('api.participant.lessons.progress');

                Route::get('/assignments/{assessment}/attachment',[ParticipantLessonController::class,'assessmentAttachment'])
                    ->name('api.participant.assignments.attachment');
                Route::get('/assignments/{assessment}/attachments/{file}',[ParticipantLessonController::class,'assessmentAttachmentFile'])
                    ->name('api.participant.assignments.attachments.download');
                Route::get('/submissions/files/{file}',[ParticipantLessonController::class,'submissionFile'])
                    ->name('api.participant.submissions.files.download');

                Route::post('/offline-actions',[ParticipantController::class,'processOfflineActions']);
                Route::get('/sync',[ParticipantController::class,'sync']);

                Route::post('/device-token',[ParticipantController::class,'deviceToken']);
                Route::delete('/device-token',[ParticipantController::class,'removeDeviceToken']);
            });
    });
});
