<?php

use App\Http\Controllers\Admin\ProgrammeManagement\ActivityController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ExecutiveDashboardController;
use App\Http\Controllers\Admin\Elearning\LessonController as AdminElearningLessonController;
use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Employer\ApplicantController;
use App\Http\Controllers\Admin\HR\AppraisalController;
use App\Http\Controllers\HR\AppraisalExportController;
use App\Http\Controllers\Admin\HR\AppraisalKpiController;
use App\Http\Controllers\Admin\HR\AppraisalWorkflowController;
use App\Http\Controllers\Admin\Elearning\AssessmentBuilderController;
use App\Http\Controllers\Learning\AssessmentController;
use App\Http\Controllers\Admin\Assets\AssetAssignmentController;
use App\Http\Controllers\Admin\Assets\AssetController;
use App\Http\Controllers\Admin\Assets\AssetDisposalController;
use App\Http\Controllers\Admin\Assets\AssetMaintenanceController;
use App\Http\Controllers\Instructor\AttendanceController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\Elearning\BulkEnrolmentController;
use App\Http\Controllers\Calendar\CalendarController;
use App\Http\Controllers\Admin\CareerAiController;
use App\Http\Controllers\Admin\Elearning\CertificateAdminController;
use App\Http\Controllers\Learning\CertificateController;
use App\Http\Controllers\Admin\Elearning\CertificateIndexController;
use App\Http\Controllers\Support\ChatbotController;
use App\Http\Controllers\Support\SupportTicketQueueController;
use App\Http\Controllers\Admin\CohortController;
use App\Http\Controllers\Admin\HR\ContractController;
use App\Http\Controllers\Admin\Elearning\CourseAssignmentController;
use App\Http\Controllers\Admin\CourseAttendanceReportController;
use App\Http\Controllers\Participant\CourseCallApplicationController;
use App\Http\Controllers\Admin\CourseCallController;
use App\Http\Controllers\Admin\CourseCallDisplayController;
use App\Http\Controllers\Learning\CourseCatalogueController;
use App\Http\Controllers\Admin\Elearning\CourseController;
use App\Http\Controllers\Admin\Elearning\CourseModuleController;
use App\Http\Controllers\Career\CoverLetterController;
use App\Http\Controllers\Career\CoverLetterUploadController;
use App\Http\Controllers\Instructor\DailyAttendanceController;
use App\Http\Controllers\Admin\ProgrammeManagement\DeliverableController;
use App\Http\Controllers\Admin\HR\EmployeeController;
use App\Http\Controllers\Admin\Jobs\EmployerAdminController;
use App\Http\Controllers\Employer\EmployerJobController;
use App\Http\Controllers\Employer\EmployerProfileController;
use App\Http\Controllers\Admin\Elearning\EnrolmentAdminController;
use App\Http\Controllers\Learning\EnrolmentController;
use App\Http\Controllers\EventCheckinController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\EventEngagementController;
use App\Http\Controllers\Admin\EventEvaluationController;
use App\Http\Controllers\Admin\EventOperationsController;
use App\Http\Controllers\EventPortalController;
use App\Http\Controllers\Admin\GlobalSearchController;
use App\Http\Controllers\Admin\Procurement\GoodsReceiptController;
use App\Http\Controllers\Admin\Elearning\GradebookController;
use App\Http\Controllers\Admin\ME\IndicatorController;
use App\Http\Controllers\Instructor\InstructorDashboardController;
use App\Http\Controllers\Employer\InterviewController;
use App\Http\Controllers\Admin\Jobs\JobAdminController;
use App\Http\Controllers\Jobs\JobApplicationController;
use App\Http\Controllers\Jobs\JobBrowseController;
use App\Http\Controllers\Jobs\JobRecommendationController;
use App\Http\Controllers\Admin\HR\KpiTemplateController;
use App\Http\Controllers\Admin\Elearning\LearningFileAdminController;
use App\Http\Controllers\Learning\LearningFileController;
use App\Http\Controllers\Learning\LessonController as LearningLessonController;
use App\Http\Controllers\Admin\HR\LeaveApprovalController;
use App\Http\Controllers\HR\LeaveRequestController;
use App\Http\Controllers\Library\LibraryController;
use App\Http\Controllers\Admin\Library\LibraryResourceController;
use App\Http\Controllers\Admin\LearningReportController;
use App\Http\Controllers\Admin\ME\MEDashboardController;
use App\Http\Controllers\Admin\Mentorship\MentorAdminController;
use App\Http\Controllers\Admin\Mentorship\MentorMatchController;
use App\Http\Controllers\Mentorship\MentorProfileController;
use App\Http\Controllers\Admin\Mentorship\MentorRecommendationController;
use App\Http\Controllers\Mentorship\MentorshipDashboardController;
use App\Http\Controllers\Mentorship\MentorshipAssistantController;
use App\Http\Controllers\Mentorship\ParticipantGoalController as MentorshipParticipantGoalController;
use App\Http\Controllers\Mentorship\MentorshipGoalController;
use App\Http\Controllers\Mentorship\MentorshipSessionController;
use App\Http\Controllers\Mentorship\ParticipantMentorController;
use App\Http\Controllers\Mentorship\MentorshipSessionReportController;
use App\Http\Controllers\Participant\GoalController as ParticipantGoalController;
use App\Http\Controllers\Admin\ProgrammeTargetController;
use App\Http\Controllers\Admin\MigrationController;
use App\Http\Controllers\Admin\ProgrammeManagement\MilestoneController;
use App\Http\Controllers\Instructor\ModuleAccessController;
use App\Http\Controllers\Admin\NotificationAdminController;
use App\Http\Controllers\Participant\NotificationController;
use App\Http\Controllers\Participant\SupportTicketController;
use App\Http\Controllers\Employer\OfferController;
use App\Http\Controllers\Admin\Jobs\OutcomeAdminController;
use App\Http\Controllers\Auth\ParticipantAuthController;
use App\Http\Controllers\Participant\DashboardController as ParticipantDashboardController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Admin\PlatformSettingsController;
use App\Http\Controllers\Participant\ProfileController;
use App\Http\Controllers\Admin\ParticipantGoalController as AdminParticipantGoalController;
use App\Http\Controllers\Admin\ProgrammeController;
use App\Http\Controllers\Admin\ProjectController;
use App\Http\Controllers\Public\PublicSurveyController;
use App\Http\Controllers\Admin\Procurement\PurchaseOrderController;
use App\Http\Controllers\Admin\Procurement\PurchaseRequestController;
use App\Http\Controllers\Admin\Procurement\QuotationController;
use Illuminate\Http\Request;
use App\Http\Controllers\Admin\ME\ResultsFrameworkController;
use App\Http\Controllers\Career\ResumeAiController;
use App\Http\Controllers\Career\ResumeController;
use App\Http\Controllers\Career\ResumeSectionController;
use App\Http\Controllers\Career\ResumeUploadController;
use App\Http\Controllers\Admin\RoleController;
use Illuminate\Support\Facades\Route;

Route::get('/shared/career/{type}/{id}', [\App\Http\Controllers\Career\DocumentShareController::class, 'shared'])
    ->where('type', 'resume|cover-letter')->whereNumber('id')
    ->middleware(['signed', 'throttle:30,1'])->name('career.documents.shared');
use App\Http\Controllers\BrandAssetController;

use App\Http\Controllers\Jobs\SavedJobController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\HR\StaffAppraisalController;
use App\Http\Controllers\Auth\StaffAuthController;
use App\Http\Controllers\Admin\HR\StaffExitController;
use App\Http\Controllers\Admin\Procurement\SupplierController;
use App\Http\Controllers\Admin\MasterLists\DepartmentController as MasterListDepartmentController;
use App\Http\Controllers\Admin\MasterLists\FundingSourceController as MasterListFundingSourceController;
use App\Http\Controllers\Admin\MasterLists\GlAccountController as MasterListGlAccountController;
use App\Http\Controllers\Admin\SurveyController;
use App\Http\Controllers\Participant\SurveyResponseController;
use App\Http\Controllers\Admin\ProgrammeManagement\TaskController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\ProgrammeManagement\WorkplanController;

Route::get('/brand-assets/{type}', [BrandAssetController::class, 'show'])
    ->whereIn('type', ['logo', 'favicon'])
    ->middleware('throttle:60,1')
    ->name('branding.asset');

// Images and videos uploaded through the Frontend CMS (served without the storage symlink).
Route::get('/cms-media/{path}', [\App\Http\Controllers\Admin\CmsMediaController::class, 'show'])
    ->where('path', 'cms/.+')
    ->name('cms.media');

// Course images (served without the storage symlink).
Route::get('/course-images/{path}', [\App\Http\Controllers\Learning\CourseImageController::class, 'show'])
    ->where('path', 'course-thumbnails/[^/]+')
    ->name('course.image');

Route::get('/app-manifest.webmanifest', [BrandAssetController::class, 'manifest'])
    ->middleware('throttle:60,1')
    ->name('manifest');

Route::get('/shared/career/portfolio/{file}', [\App\Http\Controllers\Career\ResumePortfolioController::class, 'shared'])->middleware(['signed', 'throttle:30,1'])->name('career.portfolio.shared');
Route::get('/shared/certificates/{type}/{id}', [\App\Http\Controllers\Learning\ParticipantCertificateController::class, 'shared'])->where('type','course|event')->whereNumber('id')->middleware(['signed','throttle:30,1'])->name('certificates.shared');

/*
|--------------------------------------------------------------------------
| ElevateHer360 Web Routes
|--------------------------------------------------------------------------
|
| Public, participant, staff/admin and instructor routes are consolidated
| here. Staff and instructors share /admin/dashboard. Legacy dashboard URLs
| remain only as compatibility redirects.
|
*/


Route::get('/', [\App\Http\Controllers\Public\ContentPageController::class, 'home'])->name('home');

// Public legal pages. The participant app and the app store listings link
// to these URLs, so they must stay public and keep these paths.
Route::get('/privacy-policy', [\App\Http\Controllers\Public\ContentPageController::class, 'privacy'])->name('legal.privacy');
Route::get('/terms', [\App\Http\Controllers\Public\ContentPageController::class, 'terms'])->name('legal.terms');
// Google Play links here: how to delete an account, with a request form for signed-in users.
Route::get('/account-deletion', [\App\Http\Controllers\Public\AccountDeletionController::class, 'show'])->name('account-deletion.show');
Route::post('/account-deletion', [\App\Http\Controllers\Public\AccountDeletionController::class, 'store'])
    ->middleware(['auth', 'throttle:5,1'])->name('account-deletion.store');
Route::get('/faqs', [\App\Http\Controllers\Public\ContentPageController::class, 'faqs'])->name('public.faqs');
// Participant app download page (Google Play link and QR code) and the sitemap that points search engines at it.
Route::get('/app', [\App\Http\Controllers\Public\ContentPageController::class, 'app'])->name('public.app');
Route::get('/sitemap.xml', [\App\Http\Controllers\Public\ContentPageController::class, 'sitemap'])->name('public.sitemap');
// Android App Links: lets course, job and event links open in the participant app.
Route::get('/.well-known/assetlinks.json', function () {
    $fingerprints = array_values(array_filter((array) config('app_links.android_sha256'),
        fn ($f) => preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', (string) $f)));

    return response()->json([[
        'relation' => ['delegate_permission/common.handle_all_urls'],
        'target' => [
            'namespace' => 'android_app',
            'package_name' => config('app_links.android_package'),
            'sha256_cert_fingerprints' => $fingerprints,
        ],
    ]], 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
})->name('public.assetlinks');
Route::get('/pages/{slug}', [\App\Http\Controllers\Public\ContentPageController::class, 'show'])->where('slug', '[a-z][a-z0-9-]*')->name('public.pages.show');

// Email open-tracking pixel (marks a notification as opened).
Route::get('/email/track/{token}', [\App\Http\Controllers\EmailTrackingController::class, 'track'])
    ->where('token', '[A-Za-z0-9]+')->name('email.track');

Route::middleware('guest')->group(function () {
    foreach (['mentor' => 'mentors', 'employer' => 'employers'] as $type => $path) {
        Route::get('/'.$path.'/signup', [\App\Http\Controllers\Public\PartnerSignupController::class, 'show'])->defaults('type', $type)->name('public.partners.'.$type);
        Route::post('/'.$path.'/signup', [\App\Http\Controllers\Public\PartnerSignupController::class, 'store'])->defaults('type', $type)->middleware('throttle:5,1')->name('public.partners.'.$type.'.store');

        Route::get('/'.$path.'/login', [\App\Http\Controllers\Auth\PartnerAuthController::class, 'showLogin'])->defaults('type', $type)->name('partners.'.$type.'.login');
        Route::post('/'.$path.'/login', [\App\Http\Controllers\Auth\PartnerAuthController::class, 'login'])->defaults('type', $type)->middleware('throttle:5,1')->name('partners.'.$type.'.login.attempt');
    }
});

// Mentors and employers sign out back to the public landing page.
// OneDrive file picker: the sign-in popup returns here; the opening page reads the result.
Route::get('/file-pickers/onedrive-callback', fn () => response('<!DOCTYPE html><html><head><meta charset="utf-8"><title>OneDrive</title></head><body></body></html>'))
    ->name('file-pickers.onedrive-callback');

// Two-step sign-in: the code page after the password, and each person's own on/off page.
Route::middleware('auth')->name('two-factor.')->group(function () {
    Route::get('/two-step', [\App\Http\Controllers\Auth\TwoFactorChallengeController::class, 'show'])->name('challenge');
    Route::post('/two-step', [\App\Http\Controllers\Auth\TwoFactorChallengeController::class, 'verify'])->middleware('throttle:20,1,two-step')->name('verify');
    Route::post('/two-step/email', [\App\Http\Controllers\Auth\TwoFactorChallengeController::class, 'resend'])->middleware('throttle:10,1,two-step-email')->name('resend');

    Route::middleware('verified')->prefix('account/two-step')->group(function () {
        Route::get('/', [\App\Http\Controllers\Auth\TwoFactorSettingsController::class, 'show'])->name('settings');
        Route::post('/start', [\App\Http\Controllers\Auth\TwoFactorSettingsController::class, 'start'])->middleware('throttle:10,1,two-step-setup')->name('start');
        Route::post('/confirm', [\App\Http\Controllers\Auth\TwoFactorSettingsController::class, 'confirm'])->middleware('throttle:20,1,two-step-confirm')->name('confirm');
        Route::post('/cancel', [\App\Http\Controllers\Auth\TwoFactorSettingsController::class, 'cancel'])->name('cancel');
        Route::post('/recovery-codes', [\App\Http\Controllers\Auth\TwoFactorSettingsController::class, 'recoveryCodes'])->middleware('throttle:10,1,two-step-codes')->name('recovery-codes');
        Route::delete('/', [\App\Http\Controllers\Auth\TwoFactorSettingsController::class, 'destroy'])->middleware('throttle:10,1,two-step-off')->name('destroy');
    });
});

// Fingerprint sign-in (passkeys): each person's own devices.
Route::middleware(['auth', 'verified'])->prefix('account/fingerprint')->name('passkeys.')->group(function () {
    Route::get('/', [\App\Http\Controllers\Auth\PasskeyController::class, 'index'])->name('index');
    Route::post('/options', [\App\Http\Controllers\Auth\PasskeyController::class, 'registerOptions'])->middleware('throttle:10,1,passkey-options')->name('register.options');
    Route::post('/', [\App\Http\Controllers\Auth\PasskeyController::class, 'store'])->middleware('throttle:10,1,passkey-store')->name('store');
    Route::delete('/{passkey}', [\App\Http\Controllers\Auth\PasskeyController::class, 'destroy'])->whereNumber('passkey')->name('destroy');
});

// Users given a temporary password by an administrator must choose their own first.
Route::middleware('auth')->group(function () {
    Route::get('/password/change', [\App\Http\Controllers\Auth\ForcedPasswordChangeController::class, 'show'])->name('password.change');
    Route::post('/password/change', [\App\Http\Controllers\Auth\ForcedPasswordChangeController::class, 'update'])->middleware('throttle:10,1')->name('password.change.update');
});

Route::post('/partners/logout', [\App\Http\Controllers\Auth\PartnerAuthController::class, 'logout'])
    ->middleware('auth')->name('partners.logout');

Route::prefix('admin/cms')->name('admin.cms.')->middleware(['auth', 'staff', 'permission:cms.manage'])->group(function () {
    Route::get('/', [\App\Http\Controllers\Admin\CmsPageController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\Admin\CmsPageController::class, 'store'])->name('store');
    Route::post('/media', [\App\Http\Controllers\Admin\CmsMediaController::class, 'store'])->middleware('throttle:60,1')->name('media.store');
    Route::get('/{page}/edit', [\App\Http\Controllers\Admin\CmsPageController::class, 'edit'])->name('edit');
    Route::put('/{page}', [\App\Http\Controllers\Admin\CmsPageController::class, 'update'])->name('update');
    Route::get('/{page}/preview', [\App\Http\Controllers\Admin\CmsPageController::class, 'preview'])->name('preview');
    Route::delete('/{page}', [\App\Http\Controllers\Admin\CmsPageController::class, 'destroy'])->name('destroy');
});

Route::post('/support/chatbot',[ChatbotController::class, 'message'])
    ->middleware('throttle:60,1')
    ->name('support.chatbot.message');
// Participant authentication
Route::middleware('guest')->group(function () {
    Route::get('/register', [ParticipantAuthController::class, 'create'])->name('register');
    Route::post('/register', [ParticipantAuthController::class, 'store'])->middleware('throttle:30,1,register')->name('register.store');
    Route::get('/login', [ParticipantAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [ParticipantAuthController::class, 'login'])->middleware('throttle:60,1,sign-in')->name('login.attempt');

    Route::post('/fingerprint/options', [\App\Http\Controllers\Auth\PasskeyController::class, 'loginOptions'])->middleware('throttle:30,1,passkey-login-options')->name('passkeys.login.options');
    Route::post('/fingerprint/login', [\App\Http\Controllers\Auth\PasskeyController::class, 'login'])->middleware('throttle:30,1,passkey-login')->name('passkeys.login');

    Route::get('/admin/login', [StaffAuthController::class, 'showLogin'])->name('admin.login');
    Route::post('/admin/login', [StaffAuthController::class, 'login'])->middleware('throttle:60,1,sign-in')->name('admin.login.attempt');
    Route::get('/auth/{provider}/redirect', [\App\Http\Controllers\Auth\CloudSignInController::class, 'redirect'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:20,1')->name('auth.cloud.redirect');
    Route::get('/auth/{provider}/callback', [\App\Http\Controllers\Auth\CloudSignInController::class, 'callback'])->whereIn('provider', ['google', 'microsoft'])->middleware('throttle:20,1')->name('auth.cloud.callback');

    Route::get('/forgot-password', [PasswordResetController::class, 'requestForm'])
    ->name('password.request');

Route::post('/forgot-password', [PasswordResetController::class, 'email'])
    ->middleware('throttle:10,1,password-reset')
    ->name('password.email');

Route::get('/admin/forgot-password', [PasswordResetController::class, 'staffRequestForm'])
    ->name('admin.password.request');

Route::post('/admin/forgot-password', [PasswordResetController::class, 'staffEmail'])
    ->middleware('throttle:10,1,password-reset')
    ->name('admin.password.email');

Route::get('/reset-password/{token}', [PasswordResetController::class, 'resetForm'])
    ->name('password.reset');

Route::post('/reset-password', [PasswordResetController::class, 'reset'])
    ->middleware('throttle:10,1,password-reset')
    ->name('password.update');
});

// Email links must verify even when opened on a device that is not signed in;
// the signed URL and hash check identify the user instead of the session.
// Never ends on an error page: an expired or reused link, or one opened while
// someone else is signed in, lands on a page that says what happened.
Route::get('/email/verify/{id}/{hash}', function (Request $request, string $id, string $hash) {
    $user = \App\Models\User::find($id);

    $loginPath = fn (?\App\Models\User $user) => match (true) {
        $user === null => '/login',
        $user->isStaff() => '/admin/login',
        $user->isMentor() || $user->hasRole('mentor') => '/mentors/login',
        $user->isEmployer() || $user->hasRole('employer') => '/employers/login',
        default => '/login',
    };
    // Same host as the link that was opened, so the session (and message) carries over.
    $toLogin = fn (?\App\Models\User $user) => redirect()->to(url($loginPath($user)));

    if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
        return $toLogin($user)->with('error', 'This verification link is not valid. Sign in and use "Resend verification email" to get a new one.');
    }

    $alreadyVerified = $user->hasVerifiedEmail();

    // Expired or altered link: fine if the address is already verified (email
    // apps often open links first, and people click twice); otherwise explain.
    if (! $request->hasValidSignature() && ! $alreadyVerified) {
        if ((int) $request->user()?->getKey() === (int) $user->getKey()) {
            return redirect()->route('verification.notice')
                ->with('error', 'That verification link has expired. Use "Resend verification email" below to get a new one.');
        }

        return $toLogin($user)->with('error', 'That verification link has expired. Sign in and use "Resend verification email" to get a new one.');
    }

    if (! $alreadyVerified) {
        $user->markEmailAsVerified();
        event(new \Illuminate\Auth\Events\Verified($user));
    }

    // Participants used to be activated only on sign-in; verifying now lands them
    // in the dashboard without one, so activate here too.
    if ($user->user_type === 'participant' && $user->status === 'pending') {
        $user->forceFill(['status' => 'active'])->save();
    }

    $message = $alreadyVerified ? 'Your email is already verified.' : 'Email verified.';
    $signedIn = $request->user();

    // Opened in the browser where they are already signed in: go straight in.
    if ($signedIn && (int) $signedIn->getKey() === (int) $user->getKey()) {
        return redirect()->to(\App\Support\RoleShell::homeUrl($user) ?? route('dashboard'))
            ->with('success', $message.' Welcome to ElevateHer360!');
    }

    // Someone else is signed in here (e.g. an administrator checking a new
    // account): keep their session; signing them out broke their open tabs.
    if ($signedIn) {
        return redirect()->to(\App\Support\RoleShell::homeUrl($signedIn) ?? url('/'))
            ->with('success', 'The email address '.$user->email.' is verified. '.$user->name.' can now sign in.');
    }

    return $toLogin($user)->with('success', $alreadyVerified ? 'Your email is already verified. You can sign in.' : 'Email verified. You can now sign in.');
})->middleware('throttle:20,1,verify-link')->name('verification.verify');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [ParticipantAuthController::class, 'logout'])->name('logout');

    // Browser support ticket contract: subject, description, category (optional),
    // priority (optional). StoreBrowserSupportTicketRequest applies the create
    // policy; the controller assigns requester_id from the session user.
    Route::post('/support/tickets', [SupportTicketController::class, 'store'])
        ->middleware('throttle:10,1,support-tickets')
        ->name('participant.support-tickets.store');

    Route::get('/email/verify', function (Request $request) {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->to(\App\Support\RoleShell::homeUrl($request->user()) ?? route('dashboard'));
        }

        return view('auth.verify-email');
    })->name('verification.notice');

    // Polled by the verify page so it moves on once the link is clicked on another device.
    // The throttle prefixes matter: without one, all throttled routes share a single counter
    // per user, so this polling used up the resend button's allowance (429).
    Route::get('/email/verify-status', function (Request $request) {
        $verified = $request->user()->hasVerifiedEmail();

        return response()->json([
            'verified' => $verified,
            'redirect' => $verified ? (\App\Support\RoleShell::homeUrl($request->user()) ?? route('dashboard')) : null,
        ]);
    })->middleware('throttle:30,1,verify-status')->name('verification.status');

    Route::post('/email/verification-notification', function (Request $request) {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->to(\App\Support\RoleShell::homeUrl($user) ?? route('dashboard'));
        }

        return app(\App\Services\EmailVerificationSender::class)->send($user)
            ? back()->with('success', 'A new verification link was sent to '.$user->email.'.')
            : back()->with('error', \App\Services\EmailVerificationSender::FAILED_MESSAGE);
    })->middleware('throttle:6,1,verify-send')->name('verification.send');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [ParticipantDashboardController::class, 'index'])->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/feed', [NotificationController::class, 'feed'])->middleware('throttle:120,1')->name('notifications.feed');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::patch('/notifications/read-selected', [NotificationController::class, 'readSelected'])->name('notifications.read-selected');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
});

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'staff'])
    ->group(function () {
        Route::post('/logout', [StaffAuthController::class, 'logout'])->name('logout');

        Route::get('/projects/dashboard', [ProjectController::class, 'dashboard'])
            ->middleware('permission:programmes.view')->name('projects.dashboard');

        // Programs Lead / Program Manager: every branch. Program Officer: their assigned branches.
        Route::get('/branch-oversight', [\App\Http\Controllers\Admin\ProgrammeManagement\BranchOversightController::class, 'index'])
            ->middleware('role:'.implode(',', \App\Http\Controllers\Admin\ProgrammeManagement\BranchOversightController::ROLES))
            ->name('branch-oversight.index');

        Route::delete('/programmes/bulk-delete', [ProgrammeController::class, 'bulkDestroy'])->middleware('permission:programmes.manage')->name('programmes.bulk-destroy');

        Route::resource('programmes', ProgrammeController::class)->except('show')
            ->middleware('permission:programmes.manage');

        Route::post('/programmes/{programme}/targets', [ProgrammeTargetController::class, 'store'])
            ->middleware('permission:programmes.manage')->name('programmes.targets.store');
        Route::put('/programme-targets/{target}', [ProgrammeTargetController::class, 'update'])
            ->middleware('permission:programmes.manage')->name('programme-targets.update');
        Route::delete('/programme-targets/{target}', [ProgrammeTargetController::class, 'destroy'])
            ->middleware('permission:programmes.manage')->name('programme-targets.destroy');

        Route::delete('/projects/bulk-delete', [ProjectController::class, 'bulkDestroy'])->middleware('permission:programmes.manage')->name('projects.bulk-destroy');

        Route::resource('projects', ProjectController::class)->except('show')
            ->middleware('permission:programmes.manage');

        Route::delete('/branches/bulk-delete', [BranchController::class, 'bulkDestroy'])->middleware('permission:programmes.manage')->name('branches.bulk-destroy');

        Route::resource('branches', BranchController::class)->except('show')
            ->middleware('permission:programmes.manage');

        Route::delete('/cohorts/bulk-delete', [CohortController::class, 'bulkDestroy'])->middleware(['permission:cohorts.manage','role:administrator,super-administrator,super-admin,programs-lead,program-manager'])->name('cohorts.bulk-destroy');

        Route::resource('cohorts', CohortController::class)->except('show')
            ->middleware(['permission:cohorts.manage','role:administrator,super-administrator,super-admin,programs-lead,program-manager']);

        Route::get('/roles', [RoleController::class, 'index'])
            ->middleware('permission:roles.manage')->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])
            ->middleware('permission:roles.manage')->name('roles.store');
        Route::post('/permissions', [RoleController::class, 'storePermission'])
            ->middleware('permission:permissions.manage')->name('permissions.store');
        Route::get('/roles/{role}/edit', [RoleController::class, 'edit'])
            ->middleware('permission:roles.manage')->name('roles.edit');
        Route::put('/roles/{role}', [RoleController::class, 'update'])
            ->middleware('permission:roles.manage')->name('roles.update');
    });

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'staff'])
    ->group(function () {
        Route::get('/dashboard',[AdminDashboardController::class,'index'])->name('dashboard');

        Route::get('/participants',[UserController::class,'index'])
            ->middleware('permission:users.view')->name('participants.index');

        Route::post('/participants/{user}/sync-compulsory', [UserController::class, 'syncParticipantCompulsory'])
            ->middleware('permission:users.edit')->name('participants.sync-compulsory');

        Route::delete('/participants/bulk-delete',[UserController::class,'bulkDestroy'])
            ->middleware('permission:users.delete')->name('participants.bulk-destroy');

        Route::delete('/users/bulk-delete',[UserController::class,'bulkDestroy'])
            ->middleware('permission:users.delete')->name('users.bulk-destroy');

        Route::post('/users/bulk-status',[UserController::class,'bulkStatus'])
            ->middleware('permission:users.edit')->name('users.bulk-status');

        Route::post('/users/bulk-department',[UserController::class,'bulkDepartment'])
            ->middleware('permission:users.edit')->name('users.bulk-department');

        Route::post('/users/bulk-branch',[UserController::class,'bulkBranch'])
            ->middleware('permission:users.edit')->name('users.bulk-branch');

        Route::get('/users/import-template',[UserController::class,'importTemplate'])
            ->middleware('permission:users.edit')->name('users.import-template');

        Route::post('/users/import',[UserController::class,'import'])
            ->middleware('permission:users.edit')->name('users.import');

        Route::delete('/users/{user}/two-step',[UserController::class,'resetTwoFactor'])
            ->middleware('permission:users.edit')->name('users.two-step.reset');

        Route::resource('users',UserController::class)->except(['show','destroy'])
            ->middleware('permission:users.edit');

        Route::get('/migrations',[MigrationController::class,'index'])
            ->middleware('permission:settings.manage')->name('migrations.index');
        Route::get('/migrations/create',[MigrationController::class,'create'])
            ->middleware('permission:settings.manage')->name('migrations.create');
        Route::post('/migrations',[MigrationController::class,'store'])
            ->middleware('permission:settings.manage')->name('migrations.store');
        Route::get('/migrations/{migration}',[MigrationController::class,'show'])
            ->middleware('permission:settings.manage')->name('migrations.show');

        Route::prefix('elearning')->name('elearning.')->group(function () {
            Route::get('/timetable', [\App\Http\Controllers\Admin\Elearning\TimetableController::class, 'index'])->name('timetable.index');
            Route::get('/timetable/{course}', [\App\Http\Controllers\Admin\Elearning\TimetableController::class, 'manage'])->name('timetable.manage');
            Route::post('/timetable/{course}', [\App\Http\Controllers\Instructor\CourseTimetableController::class, 'store'])->name('timetable.store');
            Route::put('/timetable/{course}/{slot}', [\App\Http\Controllers\Instructor\CourseTimetableController::class, 'update'])->name('timetable.update');
            Route::delete('/timetable/{course}/{slot}', [\App\Http\Controllers\Instructor\CourseTimetableController::class, 'destroy'])->name('timetable.destroy');
            Route::delete('/courses/bulk-delete',[CourseController::class,'bulkDestroy'])
            ->middleware('permission:courses.delete')->name('courses.bulk-destroy');

        Route::resource('courses',CourseController::class)->except(['show'])
                ->middleware('permission:courses.edit');

            Route::post('/courses/{course}/modules',[CourseModuleController::class,'store'])
                ->middleware('permission:courses.edit')->name('modules.store');
            Route::put('/courses/{course}/modules/{module}',[CourseModuleController::class,'update'])
                ->middleware('permission:courses.edit')->name('modules.update');
            Route::delete('/courses/{course}/modules/{module}',[CourseModuleController::class,'destroy'])
                ->middleware('permission:courses.delete')->name('modules.destroy');

            Route::post('/modules/{module}/lessons',[AdminElearningLessonController::class,'store'])
                ->middleware('permission:courses.edit')->name('lessons.store');
            Route::put('/modules/{module}/lessons/{lesson}',[AdminElearningLessonController::class,'update'])
                ->middleware('permission:courses.edit')->name('lessons.update');
            Route::delete('/modules/{module}/lessons/{lesson}',[AdminElearningLessonController::class,'destroy'])
                ->middleware('permission:courses.delete')->name('lessons.destroy');
        });
    });

/*
|--------------------------------------------------------------------------
| Public Learning Routes
|--------------------------------------------------------------------------
*/

Route::get(
    '/learning',
    [CourseCatalogueController::class, 'index']
)->name('learning.index');

Route::get(
    '/learning/courses/{course}',
    [CourseCatalogueController::class, 'show']
)->name('learning.course.show');

Route::get(
    '/certificates/verify/{token}',
    [CertificateController::class, 'verify']
)->name('certificates.verify');


/*
|--------------------------------------------------------------------------
| Authenticated Participant Learning Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'verified'])->group(function () {

    Route::post(
        '/learning/courses/{course}/enrol',
        [EnrolmentController::class, 'store']
    )->name('learning.enrol');

    Route::get(
        '/learning/my-courses',
        [EnrolmentController::class, 'myCourses']
    )->name('learning.my-courses');
    Route::get('/learning/my-courses/{course}', [\App\Http\Controllers\Learning\CourseLearningController::class, 'show'])
        ->middleware(\App\Http\Middleware\EnsureParticipantUser::class)->name('learning.course.dashboard');

    Route::get(
        '/learning/lessons/{lesson}',
        [LearningLessonController::class, 'show']
    )->middleware('goal.set')->name('learning.lesson.show');

    Route::post(
        '/learning/lessons/{lesson}/reading-time',
        [LearningLessonController::class, 'recordReadingTime']
    )->middleware('goal.set')->name('learning.lesson.reading-time');

    Route::post(
        '/learning/lessons/{lesson}/complete',
        [LearningLessonController::class, 'complete']
    )->middleware('goal.set')->name('learning.lesson.complete');

    Route::get(
        '/learning/assessments/{assessment}',
        [AssessmentController::class, 'show']
    )->name('learning.assessment.show');

    Route::post(
        '/learning/assessments/{assessment}',
        [AssessmentController::class, 'submit']
    )->name('learning.assessment.submit');

    Route::post(
        '/learning/assessments/{assessment}/extension-requests',
        [AssessmentController::class, 'requestExtension']
    )->name('learning.assessment.extension-request');
});


/*
|--------------------------------------------------------------------------
| Admin eLearning Routes
|--------------------------------------------------------------------------
*/

Route::prefix('admin/elearning')
    ->name('admin.elearning.')
    ->middleware(['auth', 'staff'])
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Course Files
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/courses/{course}/files',
            [LearningFileAdminController::class, 'index']
        )
            ->middleware('permission:courses.edit')
            ->name('files.index');


        /*
        |--------------------------------------------------------------------------
        | Course Assignments
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/courses/{course}/assignments',
            [CourseAssignmentController::class, 'edit']
        )
            ->middleware('permission:courses.edit')
            ->name('assignments.edit');

        Route::put(
            '/courses/{course}/assignments',
            [CourseAssignmentController::class, 'update']
        )
            ->middleware('permission:courses.edit')
            ->name('assignments.update');


        /*
        |--------------------------------------------------------------------------
        | Course Enrolments
        |--------------------------------------------------------------------------
        */

        Route::get(
            '/enrolments',
            [EnrolmentAdminController::class, 'index']
        )
            ->middleware('permission:students.view')
            ->name('enrolments.index');

        Route::delete(
            '/enrolments/bulk-delete',
            [EnrolmentAdminController::class, 'bulkDestroy']
        )
            ->middleware('permission:students.edit')
            ->name('enrolments.bulk-destroy');

        Route::post(
            '/enrolments',
            [EnrolmentAdminController::class, 'store']
        )
            ->middleware('permission:students.edit')
            ->name('enrolments.store');

        Route::put(
            '/enrolments/{enrolment}',
            [EnrolmentAdminController::class, 'update']
        )
            ->middleware('permission:students.edit')
            ->name('enrolments.update');

        Route::delete(
            '/enrolments/{enrolment}',
            [EnrolmentAdminController::class, 'destroy']
        )
            ->middleware('permission:students.edit')
            ->name('enrolments.destroy');
    });


/*
|--------------------------------------------------------------------------
| Instructor Routes
|--------------------------------------------------------------------------
*/

Route::prefix('instructor')
    ->name('instructor.')
    ->middleware(['auth', 'staff'])
    ->group(function () {

        Route::get('/dashboard', fn () => redirect()->route('admin.dashboard'))
            ->name('dashboard');

        Route::get(
            '/courses/{course}/attendance',
            [AttendanceController::class, 'create']
        )->name('attendance.create');

        Route::post(
            '/courses/{course}/attendance',
            [AttendanceController::class, 'store']
        )->name('attendance.store');

        Route::get(
            '/courses/{course}/attendance/daily',
            [DailyAttendanceController::class, 'index']
        )->name('attendance.daily');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/learning/files/{file}/download',[LearningFileController::class,'download'])
        ->name('learning.files.download');
    Route::get('/learning/submissions/files/{file}',[LearningFileController::class,'submissionFile'])
        ->name('learning.submissions.files.show');

    Route::get('/mentorship',[MentorshipDashboardController::class,'index'])->middleware('user_type:mentee,mentor')->name('mentorship.dashboard');
    Route::get('/mentorship/mentors',[ParticipantMentorController::class,'index'])->middleware('user_type:mentee')->name('mentorship.mentors.index');
    Route::post('/mentorship/mentors',[ParticipantMentorController::class,'store'])->middleware('user_type:mentee')->name('mentorship.mentors.store');
    Route::delete('/mentorship/matches/{match}',[ParticipantMentorController::class,'destroy'])->middleware('user_type:mentee')->name('mentorship.matches.destroy');
    Route::post('/mentorship/assistant',[MentorshipAssistantController::class,'message'])
        ->middleware('throttle:20,1')->middleware('user_type:mentee,mentor')->name('mentorship.assistant.message');
    Route::middleware('user_type:mentee,mentor')->prefix('mentorship/assistant')->name('mentorship.assistant.')->group(function () {
        Route::patch('/messages/{message}/save',[MentorshipAssistantController::class,'toggleSave'])->whereNumber('message')->name('save');
        Route::delete('/history',[MentorshipAssistantController::class,'clearHistory'])->name('clear');
        Route::post('/actions/{action}/approve',[MentorshipAssistantController::class,'approveAction'])->whereNumber('action')->name('actions.approve');
        Route::post('/actions/{action}/dismiss',[MentorshipAssistantController::class,'dismissAction'])->whereNumber('action')->name('actions.dismiss');
        Route::post('/actions/{action}/complete',[MentorshipAssistantController::class,'toggleComplete'])->whereNumber('action')->name('actions.complete');
    });
    Route::get('/mentorship/mentor-profile',[MentorProfileController::class,'edit'])->middleware('user_type:mentor')->name('mentorship.mentor-profile.edit');
    Route::put('/mentorship/mentor-profile',[MentorProfileController::class,'update'])->middleware('user_type:mentor')->name('mentorship.mentor-profile.update');
    Route::post('/mentorship/matches/{match}/sessions',[MentorshipSessionController::class,'store'])->middleware('user_type:mentee,mentor')->name('mentorship.sessions.store');
    Route::put('/mentorship/sessions/{session}/complete',[MentorshipSessionController::class,'complete'])->middleware('user_type:mentee,mentor')->name('mentorship.sessions.complete');
    Route::post('/mentorship/sessions/{session}/reports',[MentorshipSessionReportController::class,'store'])->middleware('user_type:mentee,mentor')->name('mentorship.sessions.reports.store');
    Route::post('/mentorship/goals/{goal}/review',[MentorshipParticipantGoalController::class,'review'])
        ->whereNumber('goal')->middleware('user_type:mentee,mentor')->name('mentorship.participant-goals.review');

    Route::get('/goals/first',[ParticipantGoalController::class,'first'])->name('goals.first');
    Route::post('/profile/goals',[ParticipantGoalController::class,'store'])->name('profile.goals.store');
    Route::put('/profile/goals/{goal}',[ParticipantGoalController::class,'update'])->name('profile.goals.update');
    Route::put('/profile/goals/{goal}/progress',[ParticipantGoalController::class,'progress'])->name('profile.goals.progress');
    Route::delete('/profile/goals/{goal}',[ParticipantGoalController::class,'destroy'])->name('profile.goals.destroy');
});

Route::prefix('admin/elearning')->name('admin.elearning.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/courses/{course}/assessments',[AssessmentBuilderController::class,'index'])
        ->middleware('permission:courses.edit')->name('assessments.index');
    Route::post('/courses/{course}/assessments',[AssessmentBuilderController::class,'store'])
        ->middleware('permission:courses.edit')->name('assessments.store');
    Route::get('/courses/{course}/assessments/{assessment}',[AssessmentBuilderController::class,'edit'])
        ->middleware('permission:courses.edit')->name('assessments.edit');
    Route::patch('/courses/{course}/assessments/{assessment}/publish',[AssessmentBuilderController::class,'togglePublish'])
        ->middleware('permission:courses.edit')->name('assessments.publish');
    Route::post('/courses/{course}/assessments/{assessment}/questions',[AssessmentBuilderController::class,'addQuestion'])
        ->middleware('permission:courses.edit')->name('questions.store');
    Route::delete('/courses/{course}/assessments/{assessment}/questions/{question}',[AssessmentBuilderController::class,'destroyQuestion'])
        ->middleware('permission:courses.delete')->name('questions.destroy');

    Route::get('/courses/{course}/gradebook',[GradebookController::class,'index'])
        ->middleware('permission:courses.edit')->name('gradebook.index');
    Route::get('/gradebook/{attempt}',[GradebookController::class,'edit'])
        ->middleware('permission:courses.edit')->name('gradebook.edit');
    Route::put('/gradebook/{attempt}',[GradebookController::class,'update'])
        ->middleware('permission:courses.edit')->name('gradebook.update');

    Route::get('/bulk-enrolment',[BulkEnrolmentController::class,'create'])
        ->middleware('permission:students.edit')->name('bulk-enrolment.create');
    Route::post('/bulk-enrolment',[BulkEnrolmentController::class,'store'])
        ->middleware('permission:students.edit')->name('bulk-enrolment.store');
    Route::post('/bulk-enrolment/enroll-selected',[BulkEnrolmentController::class,'enrollSelected'])
        ->middleware('permission:students.edit')->name('bulk-enrolment.enroll-selected');

    Route::post('/courses/{course}/files',[LearningFileAdminController::class,'store'])
        ->middleware('permission:courses.edit')->name('files.store');

    Route::post('/certificates/{certificate}/generate',[CertificateAdminController::class,'generate'])
        ->middleware('permission:courses.edit')->name('certificates.generate');
});

Route::prefix('admin/mentorship')->name('admin.mentorship.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/mentors/create', [MentorAdminController::class, 'create'])->middleware('permission:mentors.manage')->name('mentors.create');
    Route::post('/mentors', [MentorAdminController::class, 'store'])->middleware('permission:mentors.manage')->name('mentors.store');
    Route::get('/mentors/{mentor}/edit', [MentorAdminController::class, 'edit'])->middleware('permission:mentors.manage')->name('mentors.edit');
    Route::put('/mentors/{mentor}', [MentorAdminController::class, 'update'])->middleware('permission:mentors.manage')->name('mentors.update');
    Route::get('/mentors',[MentorAdminController::class,'index'])
        ->middleware('permission:mentors.manage')->name('mentors.index');
    Route::post('/mentors/{mentor}/approve',[MentorAdminController::class,'approve'])
        ->middleware('permission:mentors.manage')->name('mentors.approve');
    Route::post('/mentors/{mentor}/reject',[MentorAdminController::class,'reject'])
        ->middleware('permission:mentors.manage')->name('mentors.reject');
    Route::delete('/mentors/{mentor}',[MentorAdminController::class,'destroy'])
        ->middleware('permission:mentors.manage')->name('mentors.destroy');

    Route::delete('/mentors/bulk-delete',[MentorAdminController::class,'bulkDestroy'])
        ->middleware('permission:mentors.manage')->name('mentors.bulk-destroy');

    Route::get('/matches',[MentorMatchController::class,'index'])
        ->middleware('permission:mentorship.match')->name('matches.index');
    Route::post('/matches',[MentorMatchController::class,'store'])
        ->middleware('permission:mentorship.match')->name('matches.store');
    Route::put('/matches/{match}',[MentorMatchController::class,'update'])
        ->middleware('permission:mentorship.match')->name('matches.update');
    Route::delete('/matches/{match}',[MentorMatchController::class,'destroy'])
        ->middleware('permission:mentorship.match')->name('matches.destroy');

    Route::delete('/matches/bulk-delete',[MentorMatchController::class,'bulkDestroy'])
        ->middleware('permission:mentorship.match')->name('matches.bulk-destroy');
});

Route::get('/jobs',[JobBrowseController::class,'index'])->name('jobs.index');

// Static job paths must be declared before /jobs/{job} so they are not
// interpreted as a job model key such as "saved" or "recommendations".
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/jobs/saved',[SavedJobController::class,'index'])->name('jobs.saved');
    Route::get('/jobs/recommendations',[JobRecommendationController::class,'index'])->name('jobs.recommendations');
});

Route::get('/jobs/{job}',[JobBrowseController::class,'show'])->name('jobs.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('/jobs/{job}/apply',[JobApplicationController::class,'store'])->name('jobs.apply');
    Route::get('/my-job-applications',[JobApplicationController::class,'index'])->name('jobs.applications');
    Route::post('/job-applications/{application}/withdraw',[JobApplicationController::class,'withdraw'])->name('jobs.withdraw');

    Route::post('/mentorship/matches/{match}/goals',[MentorshipGoalController::class,'store'])->middleware('user_type:mentee,mentor')->name('mentorship.goals.store');
    Route::put('/mentorship/goals/{goal}',[MentorshipGoalController::class,'update'])->middleware('user_type:mentee,mentor')->name('mentorship.goals.update');

    Route::get('/employer/profile',[EmployerProfileController::class,'edit'])->middleware('user_type:employer')->name('employer.profile.edit');
    Route::put('/employer/profile',[EmployerProfileController::class,'update'])->middleware('user_type:employer')->name('employer.profile.update');
    Route::get('/employer/jobs',[EmployerJobController::class,'index'])->middleware('user_type:employer')->name('employer.jobs.index');
    Route::post('/employer/jobs',[EmployerJobController::class,'store'])->middleware('user_type:employer')->name('employer.jobs.store');
    Route::get('/employer/applicants',[ApplicantController::class,'index'])->middleware('user_type:employer')->name('employer.applicants.index');
    Route::put('/employer/applicants/{application}/status',[ApplicantController::class,'status'])->middleware('user_type:employer')->name('employer.applicants.status');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/mentorship/mentees/{mentee}/recommendations',[MentorRecommendationController::class,'show'])
        ->middleware('permission:mentorship.match')->name('mentorship.recommendations');

    Route::delete('/jobs/employers/bulk-delete',[EmployerAdminController::class,'bulkDestroy'])
        ->middleware('permission:employers.approve')->name('jobs.employers.bulk-destroy');

    Route::get('/jobs/employers',[EmployerAdminController::class,'index'])
        ->middleware('permission:employers.approve')->name('jobs.employers.index');
    Route::get('/jobs/employers/create', [EmployerAdminController::class, 'create'])->middleware('permission:employers.approve')->name('jobs.employers.create');
    Route::post('/jobs/employers', [EmployerAdminController::class, 'store'])->middleware('permission:employers.approve')->name('jobs.employers.store');
    Route::get('/jobs/employers/{employer}/edit', [EmployerAdminController::class, 'edit'])->middleware('permission:employers.approve')->name('jobs.employers.edit');
    Route::put('/jobs/employers/{employer}', [EmployerAdminController::class, 'update'])->middleware('permission:employers.approve')->name('jobs.employers.update');
    Route::post('/jobs/employers/{employer}/approve',[EmployerAdminController::class,'approve'])
        ->middleware('permission:employers.approve')->name('jobs.employers.approve');
    Route::post('/jobs/employers/{employer}/reject',[EmployerAdminController::class,'reject'])
        ->middleware('permission:employers.approve')->name('jobs.employers.reject');
    Route::delete('/jobs/employers/{employer}',[EmployerAdminController::class,'destroy'])
        ->middleware('permission:employers.approve')->name('jobs.employers.destroy');

    Route::get('/jobs',[JobAdminController::class,'index'])
        ->middleware('permission:jobs.manage')->name('jobs.index');

    Route::delete('/jobs/bulk-delete',[JobAdminController::class,'bulkDestroy'])
        ->middleware('permission:jobs.manage')->name('jobs.bulk-destroy');

    Route::post('/jobs',[JobAdminController::class,'store'])
        ->middleware('permission:jobs.manage')->name('jobs.store');
    Route::post('/jobs/import',[JobAdminController::class,'import'])
        ->middleware('permission:jobs.manage')->name('jobs.import');

    Route::get('/jobs/applications',[\App\Http\Controllers\Admin\Jobs\JobApplicationAdminController::class,'index'])
        ->middleware('permission:jobs.manage')->name('jobs.applications.index');

    Route::put('/jobs/{job}',[JobAdminController::class,'update'])
        ->middleware('permission:jobs.manage')->name('jobs.update');
    Route::delete('/jobs/{job}',[JobAdminController::class,'destroy'])
        ->middleware('permission:jobs.manage')->name('jobs.destroy');
    Route::post('/jobs/{job}/publish',[JobAdminController::class,'publish'])
        ->middleware('permission:jobs.manage')->name('jobs.publish');
    Route::post('/jobs/{job}/reject',[JobAdminController::class,'reject'])
        ->middleware('permission:jobs.manage')->name('jobs.reject');

    Route::get('/outcomes',[OutcomeAdminController::class,'index'])
        ->middleware('permission:meal.view')->name('jobs.outcomes.index');
    Route::post('/outcomes/{outcome}/verify',[OutcomeAdminController::class,'verify'])
        ->middleware('permission:meal.manage')->name('jobs.outcomes.verify');
    Route::post('/outcomes/{outcome}/reject',[OutcomeAdminController::class,'reject'])
        ->middleware('permission:meal.manage')->name('jobs.outcomes.reject');
});

Route::middleware(['auth', 'verified'])->group(function () {
    // The digital library is for signed-in members only; guests are sent to sign in.
    Route::get('/library',[LibraryController::class,'index'])->name('library.index');
    Route::get('/library/{resource}',[LibraryController::class,'show'])->name('library.show');
    Route::get('/library/{resource}/cover',[LibraryController::class,'cover'])->name('library.cover');
    Route::get('/library/{resource}/download',[LibraryController::class,'download'])->name('library.download');

    Route::get('/career/resumes',[ResumeController::class,'index'])->name('career.resume.index');
    Route::get('/career/resumes/create',[ResumeController::class,'create'])->name('career.resume.create');
    Route::post('/career/resumes',[ResumeController::class,'store'])->name('career.resume.store');
    Route::post('/career/resumes/{resume}/portfolio-files', [\App\Http\Controllers\Career\ResumePortfolioController::class, 'store'])->name('career.portfolio.store');
    Route::post('/career/resumes/{resume}/extras/{section}', [\App\Http\Controllers\Career\ResumeExtrasController::class, 'store'])->where('section', 'projects|referees')->name('career.resume.extras.store');
    Route::put('/career/resumes/{resume}/extras/{section}/{id}', [\App\Http\Controllers\Career\ResumeExtrasController::class, 'update'])->where('section', 'projects|referees')->whereNumber('id')->name('career.resume.extras.update');
    Route::delete('/career/resumes/{resume}/extras/{section}/{id}', [\App\Http\Controllers\Career\ResumeExtrasController::class, 'destroy'])->where('section', 'projects|referees')->whereNumber('id')->name('career.resume.extras.destroy');
    Route::get('/career/resumes/{resume}/portfolio-files/{file}', [\App\Http\Controllers\Career\ResumePortfolioController::class, 'download'])->name('career.portfolio.download');
    Route::delete('/career/resumes/{resume}/portfolio-files/{file}', [\App\Http\Controllers\Career\ResumePortfolioController::class, 'destroy'])->name('career.portfolio.destroy');
    Route::get('/career/resumes/{resume}/edit',[ResumeController::class,'edit'])->name('career.resume.edit');
    Route::put('/career/resumes/{resume}',[ResumeController::class,'update'])->name('career.resume.update');
    Route::put('/career/resumes/{resume}/template',[ResumeController::class,'updateTemplate'])->name('career.resume.template');
    Route::get('/career/resume-templates/{template}/preview',[ResumeController::class,'previewTemplate'])->where('template','[a-z]+')->name('career.resume.template.preview');
    Route::post('/career/resumes/{resume}/default',[ResumeController::class,'makeDefault'])->name('career.resume.default');
    Route::delete('/career/resumes/{resume}',[ResumeController::class,'destroy'])->name('career.resume.destroy');
    Route::get('/career/resumes/{resume}/download',[ResumeController::class,'download'])->name('career.resume.download');

    Route::post('/career/resumes/upload',[ResumeUploadController::class,'store'])->name('career.resume.upload.store');
    Route::get('/career/resume-uploads/{upload}',[ResumeUploadController::class,'review'])->name('career.resume.upload.review');
    Route::get('/career/resume-uploads/{upload}/status',[ResumeUploadController::class,'status'])->name('career.resume.upload.status');
    Route::post('/career/resume-uploads/{upload}/import',[ResumeUploadController::class,'import'])->name('career.resume.upload.import');
    Route::get('/career/resume-uploads/{upload}/original',[ResumeUploadController::class,'original'])->name('career.resume.upload.original');
    Route::post('/career/resume-uploads/{upload}/replace',[ResumeUploadController::class,'replace'])->name('career.resume.upload.replace');
    Route::post('/career/resume-uploads/{upload}/retry',[ResumeUploadController::class,'retry'])->name('career.resume.upload.retry');
    Route::delete('/career/resume-uploads/{upload}',[ResumeUploadController::class,'destroy'])->name('career.resume.upload.destroy');

    Route::post('/career/resumes/{resume}/ai/improve',[ResumeAiController::class,'improve'])->name('career.resume.ai.improve');
    Route::post('/career/resumes/{resume}/ai/ats',[ResumeAiController::class,'ats'])->name('career.resume.ai.ats');
    Route::post('/career/resumes/{resume}/ai/tailor',[ResumeAiController::class,'tailor'])->name('career.resume.ai.tailor');
    Route::post('/career/resumes/{resume}/ai/summary',[ResumeAiController::class,'summary'])->name('career.resume.ai.summary');
    Route::post('/career/resumes/{resume}/ai/summary/apply',[ResumeAiController::class,'applySummary'])->name('career.resume.ai.summary.apply');
    Route::post('/career/cover-letters/{letter}/ai/improve',[CoverLetterController::class,'improve'])->name('career.cover-letter.ai.improve');
    Route::post('/career/cover-letters/{letter}/ai/apply',[CoverLetterController::class,'applyDraft'])->name('career.cover-letter.ai.apply');

    Route::post('/career/cover-letters',[CoverLetterController::class,'store'])->name('career.cover-letter.store');
    Route::get('/career/cover-letters/{letter}/download', [CoverLetterController::class, 'download'])->name('career.cover-letter.download');
    Route::put('/career/cover-letters/{letter}', [CoverLetterController::class, 'update'])->name('career.cover-letter.update');
    Route::delete('/career/cover-letters/{letter}', [CoverLetterController::class, 'destroy'])->name('career.cover-letter.destroy');
    Route::post('/career/documents/{type}/{id}/share', [\App\Http\Controllers\Career\DocumentShareController::class, 'share'])->where('type', 'resume|cover-letter')->whereNumber('id')->name('career.documents.share');
    Route::post('/career/cover-letters/generate',[CoverLetterController::class,'generate'])->name('career.cover-letter.generate');

    Route::post('/career/cover-letters/upload',[CoverLetterUploadController::class,'store'])->name('career.cover-letter.upload.store');
    Route::get('/career/cover-letter-uploads/{upload}',[CoverLetterUploadController::class,'review'])->name('career.cover-letter.upload.review');
    Route::get('/career/cover-letter-uploads/{upload}/status',[CoverLetterUploadController::class,'status'])->name('career.cover-letter.upload.status');
    Route::post('/career/cover-letter-uploads/{upload}/import',[CoverLetterUploadController::class,'import'])->name('career.cover-letter.upload.import');
    Route::get('/career/cover-letter-uploads/{upload}/original',[CoverLetterUploadController::class,'original'])->name('career.cover-letter.upload.original');
    Route::post('/career/cover-letter-uploads/{upload}/replace',[CoverLetterUploadController::class,'replace'])->name('career.cover-letter.upload.replace');
    Route::post('/career/cover-letter-uploads/{upload}/retry',[CoverLetterUploadController::class,'retry'])->name('career.cover-letter.upload.retry');
    Route::delete('/career/cover-letter-uploads/{upload}',[CoverLetterUploadController::class,'destroy'])->name('career.cover-letter.upload.destroy');

    Route::post('/career/resumes/{resume}/experience',[ResumeSectionController::class,'addExperience'])->name('career.resume.experience.store');
    Route::post('/career/resumes/{resume}/education',[ResumeSectionController::class,'addEducation'])->name('career.resume.education.store');
    Route::post('/career/resumes/{resume}/skills',[ResumeSectionController::class,'addSkill'])->name('career.resume.skill.store');

    Route::post('/jobs/{job}/save',[SavedJobController::class,'store'])->name('jobs.save');
    Route::delete('/jobs/{job}/save',[SavedJobController::class,'destroy'])->name('jobs.unsave');

    Route::post('/employer/applications/{application}/interviews',[InterviewController::class,'store'])->middleware('user_type:employer')->name('employer.interviews.store');
    Route::post('/employer/applications/{application}/offers',[OfferController::class,'store'])->middleware('user_type:employer')->name('employer.offers.store');
    Route::post('/library/{resource}/bookmark',[LibraryController::class,'bookmark'])->name('library.bookmark');
    Route::get('/library/{resource}/read',[LibraryController::class,'read'])->name('library.read');
    Route::get('/library/{resource}/read/file',[LibraryController::class,'readFile'])->name('library.read.file');
    Route::post('/library/{resource}/progress',[LibraryController::class,'progress'])->middleware('throttle:120,1')->name('library.progress');
    Route::post('/library/{resource}/request-download',[LibraryController::class,'requestDownload'])->middleware('throttle:10,1')->name('library.request-download');
    Route::get('/my-library',[LibraryController::class,'mine'])->name('library.mine');
});

Route::prefix('admin/library')->name('admin.library.')->middleware(['auth','staff','permission:library.manage'])->group(function () {
    Route::get('/',[LibraryResourceController::class,'index'])->name('index');
    Route::delete('/bulk-delete',[LibraryResourceController::class,'bulkDestroy'])->name('bulk-destroy');
    Route::get('/requests',[\App\Http\Controllers\Admin\Library\LibraryDownloadRequestController::class,'index'])->name('requests.index');
    Route::post('/requests/{downloadRequest}/approve',[\App\Http\Controllers\Admin\Library\LibraryDownloadRequestController::class,'approve'])->whereNumber('downloadRequest')->name('requests.approve');
    Route::post('/requests/{downloadRequest}/decline',[\App\Http\Controllers\Admin\Library\LibraryDownloadRequestController::class,'decline'])->whereNumber('downloadRequest')->name('requests.decline');
    Route::post('/',[LibraryResourceController::class,'store'])->name('store');
    Route::post('/bulk',[LibraryResourceController::class,'bulkStore'])->name('bulk-store');
    Route::post('/categories',[\App\Http\Controllers\Admin\Library\LibraryCategoryController::class,'store'])->name('categories.store');
    Route::put('/categories/{category}',[\App\Http\Controllers\Admin\Library\LibraryCategoryController::class,'update'])->whereNumber('category')->name('categories.update');
    Route::delete('/categories/{category}',[\App\Http\Controllers\Admin\Library\LibraryCategoryController::class,'destroy'])->whereNumber('category')->name('categories.destroy');
    Route::put('/{resource}',[LibraryResourceController::class,'update'])->name('update');
    Route::delete('/{resource}',[LibraryResourceController::class,'destroy'])->name('destroy');
});

Route::prefix('admin/career-ai')->name('admin.career-ai.')->middleware(['auth', 'staff', 'permission:settings.manage'])->group(function () {
    Route::get('/',[CareerAiController::class,'index'])->name('index');
    Route::put('/',[CareerAiController::class,'update'])->name('update');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/calendar',[CalendarController::class,'index'])->name('calendar.index');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function () {
    Route::middleware('permission:users.delete')->prefix('account-deletions')->name('account-deletions.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\AccountDeletionController::class, 'index'])->name('index');
        Route::post('/{deletionRequest}/complete', [\App\Http\Controllers\Admin\AccountDeletionController::class, 'complete'])->whereNumber('deletionRequest')->name('complete');
        Route::post('/{deletionRequest}/reject', [\App\Http\Controllers\Admin\AccountDeletionController::class, 'reject'])->whereNumber('deletionRequest')->name('reject');
    });
    Route::get('/participant-goals',[AdminParticipantGoalController::class,'index'])
        ->middleware('permission:users.view')->name('participant-goals.index');

    Route::delete('/participant-goals/bulk-delete',[AdminParticipantGoalController::class,'bulkDestroy'])
        ->middleware('permission:users.delete')->name('participant-goals.bulk-destroy');

    Route::get('/workplans',[WorkplanController::class,'index'])->middleware('permission:workplans.view')->name('workplans.index');
    Route::get('/workplans/{workplan}/source',[WorkplanController::class,'downloadSource'])->middleware('permission:workplans.view')->name('workplans.download-source');
    Route::get('/workplans/template',[WorkplanController::class,'template'])->middleware('permission:workplans.create')->name('workplans.template');
    Route::post('/workplans',[WorkplanController::class,'store'])->middleware('permission:workplans.create')->name('workplans.store');
    Route::post('/workplans/{workplan}/submit',[WorkplanController::class,'submit'])->middleware('permission:workplans.edit')->name('workplans.submit');
    Route::post('/workplans/{workplan}/approve',[WorkplanController::class,'approve'])->middleware('permission:workplans.approve')->name('workplans.approve');
    Route::post('/workplans/{workplan}/return',[WorkplanController::class,'returnForRevision'])->middleware('permission:workplans.approve')->name('workplans.return');
    Route::post('/workplans/{workplan}/reject',[WorkplanController::class,'reject'])->middleware('permission:workplans.approve')->name('workplans.reject');
    Route::post('/workplans/{workplan}/start',[WorkplanController::class,'start'])->middleware('permission:workplans.edit')->name('workplans.start');
    Route::post('/workplans/{workplan}/complete',[WorkplanController::class,'complete'])->middleware('permission:workplans.edit')->name('workplans.complete');

    Route::post('/workplans/{workplan}/milestones',[MilestoneController::class,'store'])->middleware('permission:milestones.manage')->name('milestones.store');
    Route::put('/milestones/{milestone}',[MilestoneController::class,'update'])->middleware('permission:milestones.manage')->name('milestones.update');

    Route::post('/workplans/{workplan}/activities',[ActivityController::class,'store'])->middleware('permission:activities.manage')->name('activities.store');
    Route::put('/activities/{activity}/progress',[ActivityController::class,'updateProgress'])->middleware('permission:activities.manage')->name('activities.progress');

    Route::get('/indicators',[IndicatorController::class,'index'])->middleware('permission:indicators.view')->name('indicators.index');
    Route::delete('/indicators/bulk-delete',[IndicatorController::class,'bulkDestroy'])->middleware('permission:indicators.manage')->name('indicators.bulk-destroy');
    Route::post('/indicators',[IndicatorController::class,'store'])->middleware('permission:indicators.manage')->name('indicators.store');
    Route::post('/indicators/{indicator}/targets',[IndicatorController::class,'addTarget'])->middleware('permission:indicators.manage')->name('indicators.targets.store');
    Route::post('/indicators/{indicator}/calculate',[IndicatorController::class,'calculate'])->middleware('permission:indicators.manage')->name('indicators.calculate');
    Route::post('/indicator-results/{result}/verify',[IndicatorController::class,'verify'])->middleware('permission:indicators.verify')->name('indicator-results.verify');

    Route::get('/results-framework',[ResultsFrameworkController::class,'index'])->middleware('permission:meal.view')->name('results-framework.index');
    Route::delete('/results-framework/bulk-delete',[ResultsFrameworkController::class,'bulkDestroy'])->middleware('permission:meal.manage')->name('results-framework.bulk-destroy');
    Route::post('/results-framework',[ResultsFrameworkController::class,'store'])->middleware('permission:meal.manage')->name('results-framework.store');
    Route::post('/results-framework/{framework}/results',[ResultsFrameworkController::class,'addResult'])->middleware('permission:meal.manage')->name('results-framework.results.store');

    Route::get('/meal',[MEDashboardController::class,'index'])->middleware('permission:meal.view')->name('meal.dashboard');

    // MEAL reports and success stories; access is checked in the controllers (App\Support\MealAccess).
    Route::prefix('meal')->name('meal.')->group(function () {
        $reports = \App\Http\Controllers\Admin\ME\MealReportController::class;
        Route::get('/reports', [$reports, 'index'])->name('reports.index');
        Route::post('/reports', [$reports, 'store'])->middleware('throttle:20,1')->name('reports.store');
        Route::get('/reports/{report}', [$reports, 'show'])->name('reports.show');
        Route::put('/reports/{report}', [$reports, 'update'])->name('reports.update');
        Route::post('/reports/{report}/regenerate', [$reports, 'regenerate'])->middleware('throttle:20,1')->name('reports.regenerate');
        Route::post('/reports/{report}/approve', [$reports, 'approve'])->name('reports.approve');
        Route::post('/reports/{report}/reopen', [$reports, 'reopen'])->name('reports.reopen');
        Route::get('/reports/{report}/pdf', [$reports, 'pdf'])->name('reports.pdf');
        Route::delete('/reports/{report}', [$reports, 'destroy'])->name('reports.destroy');

        $stories = \App\Http\Controllers\Admin\ME\SuccessStoryController::class;
        Route::get('/success-stories', [$stories, 'index'])->name('stories.index');
        Route::post('/success-stories', [$stories, 'store'])->middleware('throttle:20,1')->name('stories.store');
        Route::put('/success-stories/{story}', [$stories, 'update'])->name('stories.update');
        Route::post('/success-stories/{story}/review', [$stories, 'review'])->name('stories.review');
        Route::delete('/success-stories/{story}', [$stories, 'destroy'])->name('stories.destroy');
    });
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/hr/leave-calendar', \App\Http\Controllers\HR\LeaveCalendarController::class)->middleware('staff')->name('hr.leave-calendar');
    Route::get('/hr/leave',[LeaveRequestController::class,'index'])->name('hr.leave.index');
    Route::post('/hr/leave',[LeaveRequestController::class,'store'])->name('hr.leave.store');
    Route::put('/hr/leave/{leave}',[LeaveRequestController::class,'update'])->name('hr.leave.update');
    Route::post('/hr/leave/{leave}/cancel',[LeaveRequestController::class,'cancel'])->name('hr.leave.cancel');
    Route::get('/hr/leave/{leave}/attachment',[LeaveRequestController::class,'attachment'])->name('hr.leave.attachment');

    Route::get('/staff/appraisals',[StaffAppraisalController::class,'index'])->name('staff.appraisals.index');
    Route::get('/staff/appraisals/team',[StaffAppraisalController::class,'team'])->name('staff.appraisals.team');
    Route::get('/staff/appraisals/{appraisal}',[StaffAppraisalController::class,'show'])->name('staff.appraisals.show');

    Route::put('/staff/appraisals/{appraisal}/self-assessment',[StaffAppraisalController::class,'saveSelf'])->name('staff.appraisals.self.save');
    Route::post('/staff/appraisals/{appraisal}/submit',[StaffAppraisalController::class,'submitSelf'])->name('staff.appraisals.self.submit');

    Route::put('/staff/appraisals/{appraisal}/manager-review',[StaffAppraisalController::class,'saveManager'])->name('staff.appraisals.manager.save');
    Route::post('/staff/appraisals/{appraisal}/manager-submit',[StaffAppraisalController::class,'submitManager'])->name('staff.appraisals.manager.submit');

    Route::post('/staff/appraisals/{appraisal}/acknowledge',[StaffAppraisalController::class,'acknowledge'])->name('staff.appraisals.acknowledge');

    Route::get('/staff/appraisals/{appraisal}/export/excel',[AppraisalExportController::class,'excel'])->name('staff.appraisals.export.excel');
    Route::get('/staff/appraisals/{appraisal}/print',[AppraisalExportController::class,'print'])->name('staff.appraisals.print');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/tasks',[TaskController::class,'index'])->middleware('permission:tasks.manage')->name('tasks.index');
    Route::delete('/tasks/bulk-delete',[TaskController::class,'bulkDestroy'])->middleware('permission:tasks.manage')->name('tasks.bulk-destroy');
    Route::post('/activities/{activity}/tasks',[TaskController::class,'store'])->middleware('permission:tasks.manage')->name('tasks.store');
    Route::put('/tasks/{task}',[TaskController::class,'update'])->middleware('permission:tasks.manage')->name('tasks.update');
    Route::post('/tasks/import',[\App\Http\Controllers\Staff\MondayImportController::class,'upload'])->middleware(['permission:tasks.manage','throttle:20,1'])->name('tasks.import.upload');
    Route::get('/tasks/import/{token}',[\App\Http\Controllers\Staff\MondayImportController::class,'preview'])->middleware('permission:tasks.manage')->name('tasks.import.preview');
    Route::post('/tasks/import/{token}',[\App\Http\Controllers\Staff\MondayImportController::class,'import'])->middleware(['permission:tasks.manage','throttle:20,1'])->name('tasks.import.store');

    Route::get('/deliverables',[DeliverableController::class,'index'])->middleware('permission:tasks.manage')->name('deliverables.index');
    Route::delete('/deliverables/bulk-delete',[DeliverableController::class,'bulkDestroy'])->middleware('permission:tasks.manage')->name('deliverables.bulk-destroy');
    Route::post('/activities/{activity}/deliverables',[DeliverableController::class,'store'])->middleware('permission:tasks.manage')->name('deliverables.store');
    Route::put('/deliverables/{deliverable}',[DeliverableController::class,'update'])->middleware('permission:tasks.manage')->name('deliverables.update');

    Route::prefix('hr')->name('hr.')->group(function () {
        Route::get('/jobs',[JobAdminController::class,'index'])->middleware('permission:hr.view')->name('jobs.index');
        Route::post('/jobs',[JobAdminController::class,'store'])->middleware('permission:hr.manage')->name('jobs.store');
        Route::post('/jobs/import',[JobAdminController::class,'import'])->middleware('permission:hr.manage')->name('jobs.import');
        Route::put('/jobs/{job}',[JobAdminController::class,'update'])->middleware('permission:hr.manage')->name('jobs.update');
        Route::delete('/jobs/{job}',[JobAdminController::class,'destroy'])->middleware('permission:hr.manage')->name('jobs.destroy');
        Route::post('/jobs/{job}/publish',[JobAdminController::class,'publish'])->middleware('permission:hr.manage')->name('jobs.publish');
        Route::post('/jobs/{job}/reject',[JobAdminController::class,'reject'])->middleware('permission:hr.manage')->name('jobs.reject');

        // Employee directory: see App\Support\EmployeeDirectoryAccess.
        Route::get('/employees',[EmployeeController::class,'index'])->middleware('permission:hr.view|hr.manage|employees.view|employees.manage')->name('employees.index');
        Route::delete('/employees/bulk-delete',[EmployeeController::class,'bulkDestroy'])->middleware('permission:hr.manage|employees.manage')->name('employees.bulk-destroy');
        Route::post('/employees/sync-staff',[EmployeeController::class,'syncStaff'])->middleware('permission:hr.manage|employees.manage')->name('employees.sync-staff');
        Route::post('/employees',[EmployeeController::class,'store'])->middleware('permission:hr.manage|employees.manage')->name('employees.store');

        Route::post('/employees/{employee}/contracts',[ContractController::class,'store'])->middleware('permission:hr.manage')->name('contracts.store');
        Route::get('/contracts/{contract}/document',[ContractController::class,'document'])->middleware('permission:hr.manage')->name('contracts.document');

        // Supervisors (own team), HR and administrators; each action checks
        // App\Support\LeaveApprovalAccess in the controller.
        // Leave settings: types, working week, public holidays, rules and balances (HR and administrators;
        // checked again in the controller with LeaveApprovalAccess::isHr).
        Route::controller(\App\Http\Controllers\Admin\HR\LeaveSettingsController::class)->prefix('leave-settings')->name('leave-settings.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/types', 'storeType')->name('types.store');
            Route::put('/types/{type}', 'updateType')->name('types.update');
            Route::delete('/types/{type}', 'destroyType')->name('types.destroy');
            Route::put('/rules', 'updateRules')->name('rules.update');
            Route::post('/holidays', 'storeHoliday')->name('holidays.store');
            Route::post('/holidays/copy', 'copyHolidays')->name('holidays.copy');
            Route::delete('/holidays/{date}', 'destroyHoliday')->where('date', '\d{4}-\d{2}-\d{2}')->name('holidays.destroy');
            Route::post('/balances/set-up', 'setUpBalances')->name('balances.set-up');
            Route::put('/balances/{balance}', 'updateBalance')->name('balances.update');
            Route::delete('/balances/{balance}', 'destroyBalance')->name('balances.destroy');
        });

        Route::get('/leave',[LeaveApprovalController::class,'index'])->name('leave.index');
        Route::delete('/leave/bulk-delete',[LeaveApprovalController::class,'bulkDestroy'])->middleware('role:hr,administrator,super-administrator,super-admin')->name('leave.bulk-destroy');
        Route::post('/leave/{leave}/supervisor-approve',[LeaveApprovalController::class,'supervisorApprove'])->name('leave.supervisor-approve');
        Route::post('/leave/{leave}/hr-approve',[LeaveApprovalController::class,'hrApprove'])->name('leave.hr-approve');
        Route::post('/leave/{leave}/reject',[LeaveApprovalController::class,'reject'])->name('leave.reject');
        Route::put('/leave/{leave}',[LeaveApprovalController::class,'update'])->name('leave.update');
        Route::post('/leave/{leave}/cancel',[LeaveApprovalController::class,'cancel'])->name('leave.cancel');
        Route::post('/leave/{leave}/decline-cancellation',[LeaveApprovalController::class,'declineCancellation'])->name('leave.decline-cancellation');

        Route::get('/kpi-templates',[KpiTemplateController::class,'index'])->middleware(['permission:appraisals.view','role:hr,administrator,super-administrator,super-admin'])->name('kpi-templates.index');
        Route::post('/kpi-templates',[KpiTemplateController::class,'store'])->middleware(['permission:appraisals.manage','role:hr,administrator,super-administrator,super-admin'])->name('kpi-templates.store');
        Route::put('/kpi-templates/{template}',[KpiTemplateController::class,'update'])->middleware(['permission:appraisals.manage','role:hr,administrator,super-administrator,super-admin'])->name('kpi-templates.update');
        Route::delete('/kpi-templates/{template}',[KpiTemplateController::class,'destroy'])->middleware(['permission:appraisals.manage','role:hr,administrator,super-administrator,super-admin'])->name('kpi-templates.destroy');

        Route::get('/appraisals',[AppraisalController::class,'index'])->middleware('permission:appraisals.view')->name('appraisals.index');
        Route::delete('/appraisals/bulk-delete',[AppraisalController::class,'bulkDestroy'])->middleware('permission:appraisals.manage')->name('appraisals.bulk-destroy');
        Route::get('/appraisals/{appraisal}/kpis',[AppraisalKpiController::class,'show'])->middleware('permission:appraisals.view')->name('appraisals.kpis');
        Route::post('/appraisals/{appraisal}/kpi-template',[AppraisalKpiController::class,'assignTemplate'])->middleware('permission:appraisals.manage')->name('appraisals.kpi-template');
        Route::post('/appraisals/{appraisal}/kpi-score',[AppraisalKpiController::class,'score'])->middleware('permission:appraisals.manage')->name('appraisals.kpi-score');
        Route::post('/appraisal-cycles',[AppraisalController::class,'createCycle'])->middleware('permission:appraisals.manage')->name('appraisal-cycles.store');
        Route::post('/appraisals/assign',[AppraisalController::class,'assign'])->middleware(['permission:appraisals.manage','role:hr,administrator,super-administrator,super-admin'])->name('appraisals.assign');
        Route::post('/appraisals/{appraisal}/objectives',[AppraisalController::class,'addObjective'])->middleware('permission:appraisals.manage')->name('appraisals.objectives.store');
        Route::post('/appraisals/{appraisal}/recalculate',[AppraisalController::class,'recalculate'])->middleware('permission:appraisals.manage')->name('appraisals.recalculate');
        Route::post('/appraisals/{appraisal}/finalise',[AppraisalWorkflowController::class,'finalise'])->middleware('permission:appraisals.manage')->name('appraisals.finalise');
        Route::post('/appraisals/{appraisal}/lock',[AppraisalWorkflowController::class,'lock'])->middleware('permission:appraisals.manage')->name('appraisals.lock');
        Route::post('/appraisals/{appraisal}/reopen',[AppraisalWorkflowController::class,'reopen'])->middleware('permission:appraisals.manage')->name('appraisals.reopen');

        Route::get('/exits',[StaffExitController::class,'index'])->middleware('permission:staff_exit.manage')->name('exits.index');
        Route::post('/exits',[StaffExitController::class,'store'])->middleware('permission:staff_exit.manage')->name('exits.store');
        Route::post('/exits/{exit}/clear',[StaffExitController::class,'clear'])->middleware('permission:staff_exit.manage')->name('exits.clear');
        Route::post('/exits/{exit}/complete',[StaffExitController::class,'complete'])->middleware('permission:staff_exit.manage')->name('exits.complete');
        Route::post('/exits/{exit}/exit-form',[StaffExitController::class,'sendForm'])->middleware('permission:staff_exit.manage')->name('exits.exit-form');
        Route::post('/exits/template',[StaffExitController::class,'uploadTemplate'])->middleware('permission:staff_exit.manage')->name('exits.template.store');
        Route::get('/exits/template',[StaffExitController::class,'template'])->middleware('permission:staff_exit.manage')->name('exits.template');
        Route::delete('/exits/template',[StaffExitController::class,'removeTemplate'])->middleware('permission:staff_exit.manage')->name('exits.template.destroy');
    });
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function () {
    Route::prefix('procurement')->name('procurement.')->group(function () {
        Route::get('/',\App\Http\Controllers\Admin\Procurement\ProcurementDashboardController::class)->middleware('permission:procurement.view')->name('dashboard');
        Route::get('/suppliers',[SupplierController::class,'index'])->middleware('permission:procurement.view')->name('suppliers.index');
        Route::delete('/suppliers/bulk-delete',[SupplierController::class,'bulkDestroy'])->middleware('permission:procurement.create')->name('suppliers.bulk-destroy');
        // Administrators and procurement officers add and edit suppliers; pre-qualifying needs procurement.approve.
        Route::get('/suppliers/import-template',[SupplierController::class,'importTemplate'])->middleware('permission:procurement.create|procurement.approve')->name('suppliers.import-template');
        Route::post('/suppliers/import',[SupplierController::class,'import'])->middleware('permission:procurement.create|procurement.approve')->name('suppliers.import');
        Route::post('/suppliers',[SupplierController::class,'store'])->middleware('permission:procurement.create|procurement.approve')->name('suppliers.store');
        Route::put('/suppliers/{supplier}',[SupplierController::class,'update'])->middleware('permission:procurement.create|procurement.approve')->name('suppliers.update');
        Route::post('/suppliers/{supplier}/approve',[SupplierController::class,'approve'])->middleware('permission:procurement.approve')->name('suppliers.approve');
        Route::post('/suppliers/{supplier}/status',[SupplierController::class,'status'])->middleware('permission:procurement.approve')->name('suppliers.status');

        // Procurement Admin: procurement officers, finance, management and admins
        // (procurement.view). Other staff use My Purchase Requests.
        Route::get('/requests',[PurchaseRequestController::class,'index'])->middleware('permission:procurement.view')->name('requests.index');
        Route::post('/requests',[PurchaseRequestController::class,'store'])->middleware('permission:procurement.create')->name('requests.store');
        Route::post('/requests/{purchaseRequest}/submit',[PurchaseRequestController::class,'submit'])->middleware('permission:procurement.create')->name('requests.submit');
        Route::post('/requests/{purchaseRequest}/approve',[PurchaseRequestController::class,'approve'])->middleware('permission:procurement.approve')->name('requests.approve');

        Route::get('/requests/{purchaseRequest}/quotations',[QuotationController::class,'index'])->middleware('permission:procurement.view')->name('quotations.index');
        Route::post('/requests/{purchaseRequest}/quotations',[QuotationController::class,'store'])->middleware('permission:procurement.create')->name('quotations.store');
        Route::post('/requests/{purchaseRequest}/quotation-requests',[QuotationController::class,'requestQuotations'])->middleware(['permission:procurement.create','throttle:10,1,quotation-requests'])->name('quotations.request');
        Route::post('/quotation-requests/{quotationRequest}/cancel',[QuotationController::class,'cancelRequest'])->middleware(['permission:procurement.create','throttle:20,1,quotation-request-cancel'])->name('quotations.request.cancel');
        Route::get('/quotation-requests/{quotationRequest}/document/{file}',[QuotationController::class,'requestDocument'])->whereNumber('file')->middleware('permission:procurement.view')->name('quotations.request.document');
        Route::delete('/quotation-requests/{quotationRequest}',[QuotationController::class,'destroyRequest'])->middleware('permission:procurement.create')->name('quotations.request.destroy');
        Route::delete('/quotations/{quotation}',[QuotationController::class,'destroy'])->middleware('permission:procurement.create')->name('quotations.destroy');
        // Procurement staff or an invited evaluator (checked in the controller).
        Route::get('/quotations/{quotation}/document/{file?}',[QuotationController::class,'document'])->whereNumber('file')->name('quotations.document');

        // Quotation evaluation committees and the full process report.
        Route::controller(\App\Http\Controllers\Admin\Procurement\ProcurementEvaluationController::class)->group(function () {
            Route::post('/requests/{purchaseRequest}/evaluation','saveForm')->middleware('permission:procurement.create')->name('evaluations.save');
            Route::post('/requests/{purchaseRequest}/evaluation/invite','invite')->middleware('permission:procurement.create')->name('evaluations.invite');
            Route::post('/requests/{purchaseRequest}/evaluation/close','close')->middleware('permission:procurement.create')->name('evaluations.close');
            Route::post('/requests/{purchaseRequest}/evaluation/award','award')->middleware('permission:procurement.approve')->name('evaluations.award');
            Route::post('/requests/{purchaseRequest}/renew-authorization','renewAuthorization')->middleware('permission:procurement.create|procurement.approve')->name('evaluations.renew');
            Route::delete('/evaluators/{evaluator}','removeEvaluator')->middleware('permission:procurement.create')->name('evaluations.evaluators.destroy');
            Route::get('/requests/{purchaseRequest}/evaluation-report','evaluationReport')->middleware('permission:procurement.view')->name('evaluations.report');
            Route::get('/requests/{purchaseRequest}/report','report')->middleware('permission:procurement.view')->name('report');
        });

        // Contract with the awarded supplier, printed or emailed for signing.
        Route::controller(\App\Http\Controllers\Admin\Procurement\ProcurementContractController::class)->group(function () {
            Route::post('/requests/{purchaseRequest}/contract','save')->middleware('permission:procurement.approve')->name('contracts.save');
            Route::get('/contracts/{contract}/pdf','pdf')->middleware('permission:procurement.view')->name('contracts.pdf');
            Route::post('/contracts/{contract}/send','send')->middleware(['permission:procurement.approve','throttle:10,1,supplier-contracts'])->name('contracts.send');
            Route::post('/contracts/{contract}/signed','signed')->middleware('permission:procurement.approve')->name('contracts.signed');
            Route::get('/contracts/{contract}/signed-copy','signedCopy')->middleware('permission:procurement.view')->name('contracts.signed-copy');
        });

        // Payments made to suppliers: proof of payment and the supplier's receipt.
        Route::controller(\App\Http\Controllers\Admin\Procurement\SupplierPaymentController::class)->prefix('payments')->name('payments.')->group(function () {
            Route::get('/','index')->middleware('permission:procurement.view')->name('index');
            Route::get('/{voucher}/{kind}/{file}','file')->whereIn('kind',['proof','receipt'])->whereNumber('file')->middleware('permission:procurement.view|finance.view|finance.manage|finance.approve')->name('file');
            Route::post('/{voucher}/remind','remind')->middleware('permission:procurement.create')->name('remind');
            Route::post('/{voucher}/receipt','receipt')->middleware('permission:procurement.create')->name('receipt');
        });

        Route::get('/purchase-orders',[PurchaseOrderController::class,'index'])->middleware('permission:procurement.view')->name('purchase-orders.index');
        Route::post('/purchase-orders',[PurchaseOrderController::class,'store'])->middleware('permission:procurement.approve')->name('purchase-orders.store');

        Route::get('/purchase-orders/{purchaseOrder}/pdf',[PurchaseOrderController::class,'pdf'])->middleware('permission:procurement.view')->name('purchase-orders.pdf');
        Route::post('/purchase-orders/{purchaseOrder}/send',[PurchaseOrderController::class,'send'])->middleware('permission:procurement.approve')->name('purchase-orders.send');
        Route::post('/purchase-orders/{purchaseOrder}/receive',[GoodsReceiptController::class,'store'])->middleware('permission:procurement.receive')->name('receipts.store');
    });

    // Managed pick-lists. Access is checked in the controllers
    // (App\Support\MasterListAccess): HR for departments, procurement /
    // finance for funding sources, administrators for both.
    Route::get('/gl-accounts/import-template',[MasterListGlAccountController::class,'importTemplate'])->name('gl-accounts.import-template');
    Route::post('/gl-accounts/import',[MasterListGlAccountController::class,'import'])->name('gl-accounts.import');
    foreach (['departments' => [MasterListDepartmentController::class, 'department'], 'funding-sources' => [MasterListFundingSourceController::class, 'fundingSource'], 'gl-accounts' => [MasterListGlAccountController::class, 'glAccount']] as $listPath => [$listController, $listParam]) {
        Route::get("/{$listPath}",[$listController,'index'])->name("{$listPath}.index");
        Route::post("/{$listPath}",[$listController,'store'])->name("{$listPath}.store");
        Route::delete("/{$listPath}/bulk-delete",[$listController,'bulkDestroy'])->name("{$listPath}.bulk-destroy");
        Route::put("/{$listPath}/{{$listParam}}",[$listController,'update'])->name("{$listPath}.update");
        Route::patch("/{$listPath}/{{$listParam}}/toggle",[$listController,'toggle'])->name("{$listPath}.toggle");
        Route::delete("/{$listPath}/{{$listParam}}",[$listController,'destroy'])->name("{$listPath}.destroy");
    }

    Route::prefix('assets')->name('assets.')->group(function () {
        Route::get('/dashboard', [\App\Http\Controllers\Admin\OperationsDashboardController::class, 'assets'])->middleware('permission:assets.view')->name('dashboard');
        Route::get('/',[AssetController::class,'index'])->middleware('permission:assets.view')->name('index');
        Route::delete('/bulk-delete',[AssetController::class,'bulkDestroy'])->middleware('permission:assets.manage')->name('bulk-destroy');
        Route::post('/',[AssetController::class,'store'])->middleware('permission:assets.manage')->name('store');
        // The checker need not hold an asset permission: the controller decides.
        Route::controller(\App\Http\Controllers\Admin\Assets\AssetVerificationController::class)->prefix('verification')->name('verification.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
            Route::get('/{check}', 'show')->whereNumber('check')->name('show');
            Route::post('/{check}/record', 'record')->whereNumber('check')->name('record');
            Route::post('/{check}/submit', 'submit')->whereNumber('check')->name('submit');
            Route::post('/{check}/decide', 'decide')->whereNumber('check')->name('decide');
        });
        Route::get('/import-template',[AssetController::class,'template'])->middleware('permission:assets.manage')->name('import-template');
        Route::post('/import',[AssetController::class,'import'])->middleware('permission:assets.manage')->name('import');

        Route::post('/{asset}/assign',[AssetAssignmentController::class,'assign'])->middleware('permission:assets.manage')->name('assign');
        Route::post('/assignments/{assignment}/return',[AssetAssignmentController::class,'return'])->middleware('permission:assets.manage')->name('return');

        Route::post('/{asset}/maintenance',[AssetMaintenanceController::class,'store'])->middleware('permission:assets.manage')->name('maintenance.store');
        Route::post('/maintenance/{maintenance}/complete',[AssetMaintenanceController::class,'complete'])->middleware('permission:assets.manage')->name('maintenance.complete');

        Route::post('/{asset}/disposal',[AssetDisposalController::class,'request'])->middleware('permission:assets.dispose')->name('disposal.request');
        Route::post('/{asset}/disposal/approve',[AssetDisposalController::class,'approve'])->middleware('permission:assets.dispose')->name('disposal.approve');
        Route::post('/{asset}/disposal/complete',[AssetDisposalController::class,'complete'])->middleware('permission:assets.dispose')->name('disposal.complete');
    });
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function () {
    // Open to whoever is offered the tab (App\Support\DashboardAreas), checked in the controller.
    Route::get('/administration-dashboard', [\App\Http\Controllers\Admin\OperationsDashboardController::class, 'administration'])->name('administration.dashboard');
    // Registers and stores: access is decided in App\Support\AdministrationAccess.
    Route::controller(\App\Http\Controllers\Admin\AdministrationRegisterController::class)->prefix('administration')->name('administration.')->group(function () {
        Route::get('/reports', 'reports')->name('reports');
        Route::get('/maintenance-history', 'maintenance')->name('maintenance');
        Route::name('registers.')->group(function () {
            Route::get('/entries/{entry}', 'show')->whereNumber('entry')->name('show');
            Route::put('/entries/{entry}', 'update')->whereNumber('entry')->name('update');
            Route::delete('/entries/{entry}', 'destroy')->whereNumber('entry')->name('destroy');
            Route::post('/entries/{entry}/step', 'step')->whereNumber('entry')->name('step');
            Route::get('/entries/{entry}/file', 'file')->whereNumber('entry')->name('file');
            Route::get('/{register}', 'index')->where('register', '[a-z_]+')->name('index');
            Route::post('/{register}', 'store')->where('register', '[a-z_]+')->middleware('throttle:60,1')->name('store');
        });
    });
    // Planning and performance framework: access is decided in App\Support\PlanningAccess.
    Route::prefix('planning')->name('planning.')->group(function () {
        Route::controller(\App\Http\Controllers\Admin\Planning\StrategyController::class)->prefix('strategy')->name('strategy.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::put('/{plan}', 'update')->whereNumber('plan')->name('update');
            Route::post('/{plan}/step', 'step')->whereNumber('plan')->name('step');
            Route::post('/{plan}/goals', 'storeGoal')->whereNumber('plan')->name('goals.store');
            Route::put('/goals/{goal}', 'updateGoal')->name('goals.update');
            Route::delete('/goals/{goal}', 'destroyGoal')->name('goals.destroy');
            Route::post('/goals/{goal}/objectives', 'storeObjective')->name('objectives.store');
            Route::put('/objectives/{objective}', 'updateObjective')->name('objectives.update');
            Route::delete('/objectives/{objective}', 'destroyObjective')->name('objectives.destroy');
            Route::post('/objectives/{objective}/indicators', 'storeIndicator')->name('indicators.store');
            Route::delete('/indicators/{indicator}', 'destroyIndicator')->name('indicators.destroy');
            Route::post('/indicators/{indicator}/targets', 'storeTarget')->name('targets.store');
            Route::post('/indicators/{indicator}/results', 'storeResult')->middleware('throttle:60,1')->name('results.store');
        });
        Route::controller(\App\Http\Controllers\Admin\Planning\PlanningWorkplanController::class)->group(function () {
            Route::get('/workplans', 'index')->name('workplans.index');
            Route::post('/workplans', 'store')->name('workplans.store');
            Route::get('/workplans/{workplan}', 'show')->whereNumber('workplan')->name('workplans.show');
            Route::post('/workplans/{workplan}/submit', 'submit')->name('workplans.submit');
            Route::post('/workplans/{workplan}/decide', 'decide')->name('workplans.decide');
            Route::post('/workplans/{workplan}/close', 'close')->name('workplans.close');
            Route::post('/workplans/{workplan}/deliverables', 'storeDeliverable')->name('deliverables.store');
            Route::put('/deliverables/{activity}', 'updateDeliverable')->name('deliverables.update');
            Route::delete('/deliverables/{activity}', 'destroyDeliverable')->name('deliverables.destroy');
            Route::put('/deliverables/{activity}/report', 'report')->name('deliverables.report');
        });
        // New actions and their steps use the operations records routes.
        Route::get('/actions', [\App\Http\Controllers\Admin\Planning\ActionTrackerController::class, 'index'])->name('actions.index');
        // Who sees and records what: App\Support\FundingAccess.
        Route::controller(\App\Http\Controllers\Admin\Planning\FundingController::class)->prefix('fundraising')->name('funding.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
            Route::put('/{opportunity}', 'update')->whereNumber('opportunity')->name('update');
            Route::delete('/{opportunity}', 'destroy')->whereNumber('opportunity')->name('destroy');
        });
        Route::controller(\App\Http\Controllers\Admin\Planning\IncomeController::class)->prefix('income')->name('income.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
            Route::post('/target', 'target')->name('target');
            Route::put('/{income}', 'update')->whereNumber('income')->name('update');
            Route::post('/{income}/step', 'step')->whereNumber('income')->middleware('throttle:60,1')->name('step');
        });
        Route::controller(\App\Http\Controllers\Admin\Planning\PlanChangeController::class)->prefix('changes')->name('changes.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/{change}/decide', 'decide')->name('decide');
            Route::post('/{change}/withdraw', 'withdraw')->name('withdraw');
        });
    });
    // Open to all staff; changing somebody else's booking is checked in App\Models\RoomBooking.
    Route::controller(\App\Http\Controllers\Admin\RoomBookingController::class)->prefix('meeting-rooms')->name('rooms.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::put('/{booking}', 'update')->whereNumber('booking')->name('update');
        Route::post('/{booking}/cancel', 'cancel')->whereNumber('booking')->name('cancel');
    });
    Route::controller(\App\Http\Controllers\Admin\Assets\StockController::class)->prefix('stock')->name('stock.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/movements', 'movements')->name('movements');
        Route::post('/', 'store')->middleware('throttle:60,1')->name('store');
        Route::get('/{item}', 'show')->whereNumber('item')->name('show');
        Route::put('/{item}', 'update')->whereNumber('item')->name('update');
        Route::post('/{item}/move', 'move')->whereNumber('item')->middleware('throttle:60,1')->name('move');
        Route::post('/movements/{movement}/reverse', 'reverse')->whereNumber('movement')->name('reverse');
    });
    Route::get('/compliance-dashboard', [\App\Http\Controllers\Admin\OperationsDashboardController::class, 'compliance'])->name('compliance.dashboard');
    // Register keepers see every risk, owners their own (App\Models\Risk::canManage).
    Route::controller(\App\Http\Controllers\Admin\RiskController::class)->prefix('risks')->name('risks.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::put('/{risk}', 'update')->name('update');
        Route::delete('/{risk}', 'destroy')->name('destroy');
    });
    // Operations: who sees what is decided in App\Support\OperationsAccess and OperationsRecord::visibleTo.
    Route::controller(\App\Http\Controllers\Admin\OperationsHubController::class)->prefix('operations')->name('operations.')->group(function () {
        Route::get('/', 'daily')->name('index');
        Route::get('/management', 'management')->name('management');
        Route::get('/board', 'board')->name('board');
        Route::get('/calendar', 'calendar')->name('calendar');
        Route::post('/snapshots', 'prepare')->middleware('throttle:20,1')->name('snapshots.prepare');
        Route::post('/snapshots/{snapshot}/approve', 'approve')->name('snapshots.approve');
    });
    Route::controller(\App\Http\Controllers\Admin\OperationsRecordController::class)->prefix('operations/records')->name('operations.records.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::get('/evidence/{event}', 'file')->name('file');
        Route::get('/{record}', 'show')->whereNumber('record')->name('show');
        Route::put('/{record}', 'update')->whereNumber('record')->name('update');
        Route::post('/{record}/act', 'act')->whereNumber('record')->middleware('throttle:60,1')->name('act');
    });
    // Operations managers keep every meeting, other staff see those they are invited to.
    Route::controller(\App\Http\Controllers\Admin\StaffMeetingController::class)->prefix('meetings')->name('meetings.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/people', 'people')->name('people');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::get('/{meeting}', 'show')->whereNumber('meeting')->name('show');
        Route::put('/{meeting}', 'update')->whereNumber('meeting')->name('update');
        Route::delete('/{meeting}', 'destroy')->whereNumber('meeting')->name('destroy');
        Route::post('/{meeting}/cancel', 'cancel')->whereNumber('meeting')->name('cancel');
        Route::put('/{meeting}/minutes', 'saveMinutes')->whereNumber('meeting')->name('minutes');
        Route::get('/{meeting}/minutes.pdf', 'pdf')->whereNumber('meeting')->name('pdf');
        Route::get('/{meeting}/file', 'file')->whereNumber('meeting')->name('file');
    });
    // HR, the Communications Lead and administrators (App\Support\GreetingAccess, checked in the controller).
    Route::controller(\App\Http\Controllers\Admin\GreetingMessageController::class)->prefix('greetings')->name('greetings.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{greeting}', 'update')->name('update');
        Route::delete('/{greeting}', 'destroy')->name('destroy');
        Route::post('/{greeting}/test', 'test')->middleware('throttle:10,1')->name('test');
    });
    // The email to people imported from the old learning site; same people as above.
    Route::controller(\App\Http\Controllers\Admin\ParticipantAnnouncementController::class)->prefix('participant-announcement')->name('participant-announcement.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'update')->name('update');
        Route::post('/test', 'test')->middleware('throttle:10,1')->name('test');
        Route::post('/start', 'start')->name('start');
        Route::post('/pause', 'pause')->name('pause');
        Route::post('/retry', 'retry')->name('retry');
    });
    Route::get('/communications-dashboard', \App\Http\Controllers\Admin\CommunicationsDashboardController::class)->name('communications.dashboard');
    Route::get('/placement-dashboard', \App\Http\Controllers\Admin\PlacementDashboardController::class)->name('placement.dashboard');
    // Any member of staff reports a concern; only App\Support\SafeguardingAccess::handles opens the cases.
    Route::controller(\App\Http\Controllers\Admin\SafeguardingController::class)->prefix('safeguarding')->name('safeguarding.')->group(function () {
        Route::get('/report', 'report')->name('report');
        Route::post('/report', 'store')->middleware('throttle:10,1')->name('store');
        Route::get('/', 'dashboard')->name('dashboard');
        Route::get('/cases', 'index')->name('cases.index');
        Route::get('/cases/{case}', 'show')->whereNumber('case')->name('cases.show');
        Route::put('/cases/{case}', 'update')->whereNumber('case')->name('cases.update');
    });
    // Office assistants and whoever manages administration (App\Support\OfficeCareAccess).
    Route::controller(\App\Http\Controllers\Admin\OfficeCareController::class)->prefix('office-care')->name('office-care.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/tasks', 'store')->middleware('throttle:60,1')->name('tasks.store');
        Route::put('/tasks/{task}', 'update')->whereNumber('task')->name('tasks.update');
        Route::post('/tasks/{task}/toggle', 'toggle')->whereNumber('task')->name('tasks.toggle');
        Route::post('/tasks/{task}/check', 'check')->whereNumber('task')->middleware('throttle:120,1')->name('check');
    });
    Route::get('/executive-dashboard', [ExecutiveDashboardController::class, 'index'])
        ->name('executive-dashboard');

    Route::get('/learning-reports', [LearningReportController::class, 'index'])
        ->middleware('permission:reports.view')->name('learning-reports.index');
    Route::get('/learning-reports.csv', [LearningReportController::class, 'csv'])
        ->middleware(['permission:reports.view', 'throttle:10,1'])->name('learning-reports.csv');
    Route::get('/learning-reports.pdf', [LearningReportController::class, 'pdf'])
        ->middleware(['permission:reports.view', 'throttle:10,1'])->name('learning-reports.pdf');

    Route::get('/search',GlobalSearchController::class)
        ->middleware('permission:reports.view')->name('search');

    Route::get('/settings',[SettingsController::class,'index'])
        ->middleware('permission:settings.manage')->name('settings.index');
    Route::post('/settings',[SettingsController::class,'store'])
        ->middleware('permission:settings.manage')->name('settings.store');
    Route::put('/settings/{setting}',[SettingsController::class,'update'])
        ->middleware('permission:settings.manage')->name('settings.update');
    Route::delete('/settings/bulk-delete',[SettingsController::class,'bulkDestroy'])
        ->middleware('permission:settings.manage')->name('settings.bulk-destroy');
    Route::delete('/settings/{setting}',[SettingsController::class,'destroy'])
        ->middleware('permission:settings.manage')->name('settings.destroy');
    // Administrators (always let through by the role check) and IT only, whatever permissions others hold.
    Route::get('/security-log',[\App\Http\Controllers\Admin\SecurityLogController::class,'index'])
        ->middleware('role:'.implode(',', \App\Services\ItSupportTicketService::SUPPORT_ROLES))->name('security-log.index');
    Route::get('/audit-logs',[AuditLogController::class,'index'])
        ->middleware('role:'.implode(',', \App\Services\ItSupportTicketService::SUPPORT_ROLES))->name('audit-logs.index');

    // Who sees what is decided in the controller: others are sent to their own notifications.
    Route::get('/notifications',[NotificationAdminController::class,'index'])->name('notifications.index');
    Route::post('/notifications/bulk-action',[NotificationAdminController::class,'bulkAction'])
        ->name('notifications.bulk-action');
    Route::post('/notifications',[NotificationAdminController::class,'send'])
        ->middleware('permission:notifications.send')->name('notifications.send');
});

Route::get('/events',[EventPortalController::class,'index'])->name('events.index');
Route::get('/events/{event}',[EventPortalController::class,'show'])->name('events.show');
Route::middleware(['auth', 'verified'])->group(function(){Route::post('/events/{event}/register',[EventPortalController::class,'register'])->name('events.register');});
Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function(){
 Route::get('/events',[EventController::class,'index'])->name('events.index');
 Route::delete('/events/bulk-delete',[EventController::class,'bulkDestroy'])->middleware('permission:calendar.manage')->name('events.bulk-destroy');
 Route::post('/events',[EventController::class,'store'])->middleware('permission:calendar.manage')->name('events.store');
 Route::put('/events/{event}',[EventController::class,'update'])->middleware('permission:calendar.manage')->name('events.update');
 Route::delete('/events/{event}',[EventController::class,'destroy'])->middleware('permission:calendar.manage')->name('events.destroy');
 Route::get('/events/{event}/attendance',[EventController::class,'attendance'])->name('events.attendance');
 Route::post('/events/{event}/attendance',[EventController::class,'saveAttendance'])->name('events.attendance.save');
});

Route::get('/events/{event}/calendar.ics',[EventCheckinController::class,'calendar'])->name('events.calendar');

// Shared registration and check-in links (QR codes). Open to guests: the token grants access.
Route::middleware('throttle:event-links')->group(function(){
    Route::get('/events/{event}/join/{token}',[EventCheckinController::class,'join'])->name('events.join');
    Route::post('/events/{event}/join/{token}',[EventCheckinController::class,'joinStore'])->name('events.join.store');
    Route::get('/events/{event}/check-in/{token}',[EventCheckinController::class,'checkin'])->name('events.checkin');
    Route::post('/events/{event}/check-in/{token}',[EventCheckinController::class,'checkinStore'])->name('events.checkin.store');
});

Route::middleware(['auth', 'verified'])->group(function(){
    Route::get('/feedback',[EventEngagementController::class,'feedbackIndex'])->name('participant.feedback.index');
    Route::get('/courses/{course}/feedback',[EventEngagementController::class,'courseFeedback'])->name('courses.feedback');
    Route::post('/courses/{course}/feedback',[EventEngagementController::class,'saveCourseFeedback'])->name('courses.feedback.store');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function(){
    Route::get('/events/{event}/view',[EventOperationsController::class,'show'])->name('events.view');
    Route::post('/events/{event}/reminders',[EventOperationsController::class,'saveReminder'])->name('events.reminders.store');
    Route::delete('/events/{event}/reminders/{reminder}',[EventOperationsController::class,'deleteReminder'])->name('events.reminders.destroy');
    Route::get('/events/{event}/attendance.csv',[EventOperationsController::class,'csv'])->name('events.attendance.csv');
    Route::get('/events-people',[EventOperationsController::class,'people'])->middleware('throttle:120,1')->name('events.people');
    Route::post('/events/{event}/invitations',[EventOperationsController::class,'invite'])->name('events.invitations.store');
    Route::delete('/events/{event}/invitations/{invitation}',[EventOperationsController::class,'revokeInvitation'])->name('events.invitations.destroy');
    Route::post('/events/{event}/appreciation',[EventOperationsController::class,'appreciate'])->name('events.appreciation.send');
    Route::get('/events/{event}/qr/{type}.svg',[EventOperationsController::class,'qr'])->where('type','register|checkin')->name('events.qr');
    Route::get('/events/{event}/qr-poster/{type}',[EventOperationsController::class,'poster'])->where('type','register|checkin')->name('events.qr-poster');
    Route::post('/events/{event}/links/regenerate',[EventOperationsController::class,'regenerateLinks'])->name('events.links.regenerate');

    // Event certificates: admins, the event's creator and staff assigned to the event (checked in the controller).
    Route::post('/events/{event}/certificates/send',[\App\Http\Controllers\Admin\EventCertificateController::class,'send'])->middleware('throttle:20,1')->name('events.certificates.send');
    Route::get('/events/{event}/certificates/export',[\App\Http\Controllers\Admin\EventCertificateController::class,'export'])->name('events.certificates.export');
    Route::get('/events/{event}/certificates/preview',[\App\Http\Controllers\Admin\EventCertificateController::class,'preview'])->name('events.certificates.preview');
    Route::post('/events/{event}/certificates/template',[\App\Http\Controllers\Admin\EventCertificateController::class,'storeTemplate'])->name('events.certificates.template.store');
    Route::delete('/events/{event}/certificates/template/{template}',[\App\Http\Controllers\Admin\EventCertificateController::class,'destroyTemplate'])->name('events.certificates.template.destroy');
    Route::put('/events/{event}/certificates/staff',[\App\Http\Controllers\Admin\EventCertificateController::class,'updateStaff'])->name('events.certificates.staff');

    Route::get('/attendance-analytics',[EventOperationsController::class,'analytics'])->name('attendance-analytics.index');
    Route::get('/attendance-analytics.csv',[EventOperationsController::class,'analyticsCsv'])->name('attendance-analytics.csv');
});

Route::get('/event-certificates/verify/{code}',[EventEngagementController::class,'verify'])->name('events.certificates.verify');
// Link in the certificate email: signed, so the attendee can download without signing in.
Route::get('/event-certificates/{certificate}/download',[EventEngagementController::class,'signedDownload'])
    ->middleware(['signed','throttle:30,1'])->name('events.certificates.download');

Route::middleware(['auth', 'verified'])->group(function(){
    Route::get('/events/{event}/feedback',[EventEngagementController::class,'feedback'])->name('events.feedback');
    Route::post('/events/{event}/feedback',[EventEngagementController::class,'saveFeedback'])->name('events.feedback.store');
    Route::get('/events/{event}/certificate',[EventEngagementController::class,'certificate'])->name('events.certificate');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function(){
    Route::get('/participant-feedback', [\App\Http\Controllers\Admin\ParticipantFeedbackController::class, 'index'])->name('participant-feedback.index');
    Route::post('/events/{event}/evaluation-settings',[EventEvaluationController::class,'settings'])->name('events.evaluation-settings');
    Route::get('/events/{event}/feedback',[EventEvaluationController::class,'feedback'])->name('events.feedback');
    Route::get('/events/{event}/reminder-logs',[EventEvaluationController::class,'reminderLogs'])->name('events.reminder-logs');

    Route::get('/events-calendar',[EventEvaluationController::class,'calendar'])->name('events.calendar');
    Route::get('/events-meal-report',[EventEvaluationController::class,'mealReport'])->name('events.meal-report');
    Route::get('/events-meal-report.csv',[EventEvaluationController::class,'mealCsv'])->name('events.meal-report.csv');
});

Route::prefix('admin/elearning')->name('admin.elearning.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/assignments',[CourseAssignmentController::class,'index'])
        ->middleware('permission:courses.edit')->name('assignments.index');

    Route::delete('/assignments/bulk-delete',[CourseAssignmentController::class,'bulkDestroy'])
        ->middleware('permission:courses.delete')->name('assignments.bulk-destroy');

    // IMPORTANT:
    // Do not call this route files.index because the application already has a
    // per-course route with that name: /admin/elearning/courses/{course}/files.
    Route::get('/learning-files',[LearningFileAdminController::class,'index'])
        ->middleware('permission:courses.edit')->name('learning-files.index');

    Route::delete('/learning-files/bulk-delete',[LearningFileAdminController::class,'bulkDestroy'])
        ->middleware('permission:courses.edit')->name('learning-files.bulk-destroy');

    Route::delete('/learning-files/{file}',[LearningFileAdminController::class,'destroy'])
        ->middleware('permission:courses.edit')->name('learning-files.destroy');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function(){
    Route::get('/course-attendance-report',[CourseAttendanceReportController::class,'index'])
        ->name('course-attendance-report.index');

    Route::get('/course-attendance-report.csv',[CourseAttendanceReportController::class,'csv'])
        ->name('course-attendance-report.csv');

    Route::get('/participant-attendance-summary',[CourseAttendanceReportController::class,'participant'])
        ->name('participant-attendance-summary.index');
});

Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function(){
    Route::get('/profile',[AdminProfileController::class,'edit'])->name('profile.edit');
    Route::put('/profile',[AdminProfileController::class,'update'])->name('profile.update');
    Route::put('/profile/notifications',[AdminProfileController::class,'notifications'])->name('profile.notifications');
    Route::put('/profile/password',[AdminProfileController::class,'password'])->name('profile.password');
    Route::put('/profile/signature',[AdminProfileController::class,'signature'])->middleware('throttle:20,1')->name('profile.signature');
    Route::delete('/profile/signature',[AdminProfileController::class,'forgetSignature'])->name('profile.signature.destroy');
});

/*
|--------------------------------------------------------------------------
| Phase 23 integration routes
|--------------------------------------------------------------------------
|
| The project already had certificate PDF generation but no admin index route.
| This route exposes the existing certificate management Blade through a
| dedicated index controller without altering the existing generation route.
|
*/

Route::middleware(['auth'])
    ->prefix('admin/elearning')
    ->name('admin.elearning.')
    ->group(function () {
        Route::get('/certificates', [CertificateIndexController::class, 'index'])
            ->middleware(['staff', 'permission:courses.view|reports.view|meal.view'])
            ->name('certificates.index');

        Route::delete('/certificates/bulk-delete', [CertificateIndexController::class, 'bulkDestroy'])
            ->middleware(['staff', 'permission:courses.delete'])
            ->name('certificates.bulk-destroy');
    });

Route::middleware(['auth'])
    ->prefix('admin/elearning')
    ->name('admin.elearning.')
    ->group(function () {
        Route::get(
            '/bulk-enrolment/template.csv',
            [BulkEnrolmentController::class, 'template']
        )
            ->middleware('permission:students.edit')
            ->name('bulk-enrolment.template');
    });

Route::middleware(['auth', 'staff'])->prefix('it-support/tickets')->name('it-support.tickets.')->group(function () {
    Route::get('/', [SupportTicketQueueController::class, 'index'])->name('index');
    Route::get('/{ticket}', [SupportTicketQueueController::class, 'show'])->name('show');
    Route::patch('/{ticket}/status', [SupportTicketQueueController::class, 'status'])->name('status');
    Route::patch('/{ticket}/assignee', [SupportTicketQueueController::class, 'assignee'])->name('assignee');
});

Route::middleware(['auth', \App\Http\Middleware\EnsureParticipantUser::class])->group(function () {
    Route::get('/support/tickets', [SupportTicketController::class, 'index'])
        ->name('participant.support-tickets.index');
    Route::get('/support/tickets/{ticket}', [SupportTicketController::class, 'show'])
        ->name('participant.support-tickets.show');
});

Route::middleware(['auth', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('permission:course_calls.view')->group(function () {
        Route::get('/course-calls',[CourseCallController::class,'index'])->name('course-calls.index');
        Route::get('/course-calls/{courseCall}/applications',[CourseCallController::class,'applications'])->name('course-calls.applications');
    });

    Route::middleware('permission:course_calls.manage')->group(function () {
        Route::middleware('role:administrator,super-administrator,super-admin')->group(function () {
            Route::get('/course-calls/{courseCall}/import-template', [\App\Http\Controllers\Admin\CourseCallImportController::class, 'template'])->name('course-calls.import-template');
            Route::post('/course-calls/{courseCall}/import-applications', [\App\Http\Controllers\Admin\CourseCallImportController::class, 'store'])->name('course-calls.import-applications');
        });
        Route::post('/course-calls',[CourseCallController::class,'store'])->name('course-calls.store');
        Route::put('/course-calls/{courseCall}',[CourseCallController::class,'update'])->name('course-calls.update');
        Route::delete('/course-calls/{courseCall}',[CourseCallController::class,'destroy'])->name('course-calls.destroy');
        Route::delete('/course-calls/bulk-delete',[CourseCallController::class,'bulkDestroy'])->name('course-calls.bulk-destroy');
        Route::post('/course-calls/{courseCall}/questions',[CourseCallController::class,'addQuestion'])->name('course-calls.questions.store');
        Route::put('/course-calls/{courseCall}/questions/{question}',[CourseCallController::class,'updateQuestion'])->name('course-calls.questions.update');
        Route::post('/course-calls/{courseCall}/questions/{question}/move',[CourseCallController::class,'moveQuestion'])->name('course-calls.questions.move');
        Route::delete('/course-calls/{courseCall}/questions/{question}',[CourseCallController::class,'destroyQuestion'])->name('course-calls.questions.destroy');
    });

    Route::put('/course-applications/{application}/review',[CourseCallController::class,'review'])
        ->middleware('permission:applications.review')
        ->name('course-applications.review');

    Route::middleware('permission:surveys.view')->group(function () {
        Route::get('/surveys',[SurveyController::class,'index'])->name('surveys.index');
        Route::get('/surveys/{survey}/responses',[SurveyController::class,'responses'])->name('surveys.responses');
    });

    Route::middleware('permission:surveys.manage')->group(function () {
        Route::post('/surveys',[SurveyController::class,'store'])->name('surveys.store');
        Route::delete('/surveys/bulk-delete',[SurveyController::class,'bulkDestroy'])->name('surveys.bulk-destroy');
        Route::get('/surveys/{survey}/builder',[SurveyController::class,'builder'])->name('surveys.builder');
        Route::post('/surveys/{survey}/sections',[SurveyController::class,'addSection'])->name('surveys.sections.store');
        Route::post('/surveys/{survey}/questions',[SurveyController::class,'addQuestion'])->name('surveys.questions.store');
        Route::delete('/surveys/{survey}/questions/{question}',[SurveyController::class,'destroyQuestion'])->name('surveys.questions.destroy');
        Route::put('/surveys/{survey}/scoring',[SurveyController::class,'updateScoring'])->name('surveys.scoring');
    });

    /*
     * IMPORTANT:
     * Use the controller index, not Route::view().
     * The hardened settings page requires $settings and $backups.
     */
    Route::get('/platform-settings',[PlatformSettingsController::class,'index'])
        ->middleware('permission:settings.manage')
        ->name('platform-settings.index');
    Route::put('/platform-settings/ai', [PlatformSettingsController::class, 'updateAi'])->middleware('permission:settings.manage')->name('platform-settings.ai');
    Route::patch('/platform-settings/ai/{integration}/toggle', [PlatformSettingsController::class, 'toggleAi'])->whereNumber('integration')->middleware('permission:settings.manage')->name('platform-settings.ai-toggle');
    Route::post('/platform-settings/ai-test', [PlatformSettingsController::class, 'testAi'])->middleware('permission:settings.manage')->name('platform-settings.ai-test');

    Route::put('/platform-settings/file-pickers', [PlatformSettingsController::class, 'updateFilePickers'])->middleware('permission:settings.manage')->name('platform-settings.file-pickers');
    Route::put('/platform-settings/mail', [PlatformSettingsController::class, 'updateMail'])->middleware('permission:settings.manage')->name('platform-settings.mail');
    Route::post('/platform-settings/mail-test', [PlatformSettingsController::class, 'testMail'])->middleware(['permission:settings.manage', 'throttle:10,1'])->name('platform-settings.mail-test');

    Route::put('/platform-settings/branding',[PlatformSettingsController::class,'updateBranding'])
        ->middleware('permission:settings.branding')
        ->name('platform-settings.branding');

    Route::put('/platform-settings/maintenance',[PlatformSettingsController::class,'updateMaintenance'])
        ->middleware('permission:settings.maintenance')
        ->name('platform-settings.maintenance');

    Route::post('/platform-settings/backup-now',[PlatformSettingsController::class,'backupNow'])
        ->middleware('permission:settings.backups')
        ->name('platform-settings.backup-now');

    Route::put('/platform-settings/admissions',[PlatformSettingsController::class,'updateAdmissions'])
        ->middleware('permission:settings.manage')
        ->name('platform-settings.admissions');

    Route::put('/platform-settings/login-guides',[PlatformSettingsController::class,'updateLoginGuides'])
        ->middleware('permission:settings.manage')
        ->name('platform-settings.login-guides');
});

// Staff chat (staff <-> staff, instructors <-> their course participants).
Route::middleware(['auth', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    require __DIR__.'/chat.php';
});

Route::middleware(['auth', \App\Http\Middleware\EnsureParticipantUser::class])->prefix('participant')->name('participant.')->group(function () {
    require __DIR__.'/chat.php';

    Route::get('/course-opportunities',[CourseCallApplicationController::class,'index'])->name('course-calls.index');
    Route::get('/course-opportunities/{courseCall}',[CourseCallApplicationController::class,'show'])->name('course-calls.show');
    Route::put('/course-opportunities/{courseCall}',[CourseCallApplicationController::class,'save'])->name('course-calls.save');

    Route::get('/surveys',[SurveyResponseController::class,'index'])->name('surveys.index');
    Route::get('/surveys/{survey}',[SurveyResponseController::class,'show'])->name('surveys.show');
    Route::put('/surveys/{survey}',[SurveyResponseController::class,'save'])->name('surveys.save');
});

Route::get('/surveys/{survey:slug}',[PublicSurveyController::class,'show'])->name('surveys.public.show');
Route::post('/surveys/{survey:slug}',[PublicSurveyController::class,'store'])->middleware('throttle:60,1,public-survey')->name('surveys.public.store');
Route::get('/surveys/{survey:slug}/qr.svg',[PublicSurveyController::class,'qr'])->name('surveys.public.qr');

Route::middleware(['auth', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    Route::put('/surveys/{survey}/reorder',[SurveyController::class,'reorder'])
        ->middleware('permission:surveys.manage')
        ->name('surveys.reorder');

    Route::put('/surveys/{survey}/assignments',[SurveyController::class,'assignments'])
        ->middleware('permission:surveys.manage')
        ->name('surveys.assignments');

    Route::get('/surveys/{survey}/responses.csv',[SurveyController::class,'exportCsv'])
        ->middleware('permission:survey_responses.export')
        ->name('surveys.responses.csv');

    Route::put('/platform-settings/storage',[PlatformSettingsController::class,'updateStorage'])
        ->middleware('permission:settings.backups')
        ->name('platform-settings.storage');
});

/* Course-call detail/edit routes */
Route::middleware(['auth', 'staff'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/course-calls/{courseCall}', [CourseCallController::class, 'show'])
            ->middleware('permission:course_calls.view')
            ->name('course-calls.show');

        Route::get('/course-calls/{courseCall}/edit', [CourseCallController::class, 'edit'])
            ->middleware('permission:course_calls.manage')
            ->name('course-calls.edit');
    });

Route::middleware(['auth', 'staff'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get(
            '/course-calls/{courseCall}/qr.svg',
            [CourseCallDisplayController::class, 'qr']
        )
            ->middleware('permission:course_calls.view')
            ->name('course-calls.qr');
    });

/* Participant Help & Support */
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/participant/help', [\App\Http\Controllers\Participant\HelpController::class, 'index'])->name('participant.help');
});
Route::prefix('admin')->name('admin.')->middleware(['auth','staff','permission:settings.manage','role:administrator,super-administrator,super-admin'])->group(function () {
    Route::get('/support-settings', [\App\Http\Controllers\Admin\SupportSettingsController::class, 'edit'])->name('support-settings.edit');
    Route::put('/support-settings', [\App\Http\Controllers\Admin\SupportSettingsController::class, 'update'])->name('support-settings.update');
});
Route::prefix('admin/elearning/certificates/templates')
    ->name('admin.elearning.certificates.templates.')
    ->middleware([
        'auth',
        'staff',
        'permission:courses.edit',
        'role:administrator,super-administrator,super-admin',
    ])
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Admin\Elearning\CertificateAdminController::class,'templates'])
            ->name('index');

        Route::post('/', [\App\Http\Controllers\Admin\Elearning\CertificateAdminController::class,'storeTemplate'])
            ->name('store');

        Route::put('/{template}', [\App\Http\Controllers\Admin\Elearning\CertificateAdminController::class,'updateTemplate'])
            ->name('update');

        Route::get('/{template}/design', [\App\Http\Controllers\Admin\Elearning\CertificateAdminController::class,'designTemplate'])
            ->name('design');

        Route::put('/{template}/design', [\App\Http\Controllers\Admin\Elearning\CertificateAdminController::class,'updateTemplateLayout'])
            ->name('design.update');

        Route::get('/{template}/preview', [\App\Http\Controllers\Admin\Elearning\CertificateAdminController::class,'previewTemplate'])
            ->name('preview');

        Route::patch('/{template}/toggle', [\App\Http\Controllers\Admin\Elearning\CertificateAdminController::class,'toggleTemplate'])
            ->name('toggle');

        Route::delete('/{template}', [\App\Http\Controllers\Admin\Elearning\CertificateAdminController::class,'destroyTemplate'])
            ->name('destroy');
    });
Route::middleware(['auth','staff','role:instructor,trainer,administrator,super-administrator,super-admin'])
    ->prefix('instructor/courses')->name('instructor.courses.')
    ->group(function () {
        Route::get('/{course}/manage', [\App\Http\Controllers\Instructor\CourseManagementController::class,'show'])->name('manage');
        Route::post('/{course}/timetable', [\App\Http\Controllers\Instructor\CourseTimetableController::class, 'store'])->name('timetable.store');
        Route::put('/{course}/timetable/{slot}', [\App\Http\Controllers\Instructor\CourseTimetableController::class, 'update'])->name('timetable.update');
        Route::delete('/{course}/timetable/{slot}', [\App\Http\Controllers\Instructor\CourseTimetableController::class, 'destroy'])->name('timetable.destroy');
        Route::post('/{course}/modules', [\App\Http\Controllers\Instructor\CourseManagementController::class,'storeModule'])->name('modules.store');
        Route::delete('/{course}/modules/{module}', [\App\Http\Controllers\Instructor\CourseManagementController::class,'destroyModule'])->name('modules.destroy');
        Route::post('/{course}/modules/{module}/lessons', [\App\Http\Controllers\Instructor\CourseManagementController::class,'storeLesson'])->name('lessons.store');
        Route::delete('/{course}/modules/{module}/lessons/{lesson}', [\App\Http\Controllers\Instructor\CourseManagementController::class,'destroyLesson'])->name('lessons.destroy');
        Route::post('/{course}/assessments', [\App\Http\Controllers\Instructor\CourseManagementController::class,'storeAssessment'])->name('assessments.store');
        Route::get('/{course}/module-access', [ModuleAccessController::class,'index'])->name('module-access');
        Route::put('/{course}/module-access/settings', [ModuleAccessController::class,'settings'])->name('module-access.settings');
        Route::put('/{course}/module-access/{module}/release', [ModuleAccessController::class,'release'])->name('module-access.release');
        Route::put('/{course}/assessments/{assessment}/group-deadlines', [\App\Http\Controllers\Instructor\CourseManagementController::class,'updateCohortDeadlines'])->name('assessments.group-deadlines');
        Route::post('/{course}/assessments/{assessment}/questions', [\App\Http\Controllers\Instructor\CourseManagementController::class,'addQuestion'])->name('assessments.questions.store');
        Route::get('/{course}/assessments/{assessment}/questions/template', [\App\Http\Controllers\Instructor\CourseManagementController::class,'downloadQuestionTemplate'])->name('assessments.questions.template');
        Route::post('/{course}/assessments/{assessment}/questions/import', [\App\Http\Controllers\Instructor\CourseManagementController::class,'importQuestions'])->name('assessments.questions.import');
        Route::put('/{course}/assessments/{assessment}/questions/{question}', [\App\Http\Controllers\Instructor\CourseManagementController::class,'updateQuestion'])->name('assessments.questions.update');
        Route::delete('/{course}/assessments/{assessment}/questions/{question}', [\App\Http\Controllers\Instructor\CourseManagementController::class,'destroyQuestion'])->name('assessments.questions.destroy');
        Route::put('/{course}/participants/{enrolment}', [\App\Http\Controllers\Instructor\CourseManagementController::class,'updateParticipant'])->name('participants.update');
    });
/*
|--------------------------------------------------------------------------
| Instructor / Trainer My Courses
|--------------------------------------------------------------------------
| Staff enter through /admin/dashboard. Legacy /instructor/dashboard
| redirects to the shared dashboard.
*/
Route::get('/admin/my-courses', [\App\Http\Controllers\Instructor\InstructorDashboardController::class, 'myCourses'])
    ->middleware(['auth','staff','role:instructor,trainer,administrator,super-administrator,super-admin'])
    ->name('admin.my-courses');

/*
|--------------------------------------------------------------------------
| Instructor appointments
|--------------------------------------------------------------------------
| Participants request a time with an instructor of one of their courses
| (participant side: /appointments); the instructor approves, declines or
| proposes another time here. Rules live in App\Services\AppointmentService.
*/
Route::middleware(['auth','staff','role:instructor,trainer,administrator,super-administrator,super-admin'])
    ->prefix('admin/appointments')
    ->name('instructor.appointments.')
    ->controller(\App\Http\Controllers\Instructor\AppointmentController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{appointment}/approve', 'approve')->whereNumber('appointment')->name('approve');
        Route::post('/{appointment}/decline', 'decline')->whereNumber('appointment')->name('decline');
        Route::post('/{appointment}/propose', 'propose')->whereNumber('appointment')->name('propose');
        Route::post('/{appointment}/cancel', 'cancel')->whereNumber('appointment')->name('cancel');
        Route::post('/{appointment}/complete', 'complete')->whereNumber('appointment')->name('complete');
    });

Route::middleware(['auth','verified',\App\Http\Middleware\EnsureParticipantUser::class])
    ->prefix('appointments')
    ->name('appointments.')
    ->controller(\App\Http\Controllers\Participant\AppointmentController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::post('/{appointment}/accept', 'accept')->whereNumber('appointment')->name('accept');
        Route::post('/{appointment}/decline-proposal', 'declineProposal')->whereNumber('appointment')->name('decline-proposal');
        Route::post('/{appointment}/cancel', 'cancel')->whereNumber('appointment')->name('cancel');
    });
Route::middleware(['auth','staff','role:instructor,trainer,administrator,super-administrator,super-admin'])
    ->group(function () {
        Route::get(
            '/instructor/courses/{course}/modules/{module}/lessons/{lesson}/file',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'downloadLessonFile']
        )->name('instructor.courses.lessons.file');

        Route::get(
            '/instructor/courses/{course}/assessments/{assessment}/file',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'downloadAssessmentFile']
        )->name('instructor.courses.assessments.file');

        Route::delete(
            '/instructor/courses/{course}/files/{file}',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'destroyFile']
        )->name('instructor.courses.files.destroy');
    });
Route::middleware(['auth','staff','role:instructor,trainer,administrator,super-administrator,super-admin'])
    ->prefix('instructor/courses')
    ->group(function () {
        Route::put(
            '/{course}',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'updateCourse']
        )->name('instructor.courses.update');

        Route::post(
            '/{course}/announcements',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'storeAnnouncement']
        )->name('instructor.courses.announcements.store');

        Route::delete(
            '/{course}/announcements/{announcement}',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'destroyAnnouncement']
        )->name('instructor.courses.announcements.destroy');

        Route::put(
            '/{course}/submissions/{attempt}/review',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'reviewSubmission']
        )->name('instructor.courses.submissions.review');

        Route::delete(
            '/{course}/submissions/{attempt}',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'destroySubmission']
        )->name('instructor.courses.submissions.destroy');

        Route::post('/{course}/submissions/ai-mark', [\App\Http\Controllers\Instructor\CourseManagementController::class, 'aiMarkSubmissions'])->name('instructor.courses.submissions.ai-mark');
        Route::post('/{course}/submissions/ai-approve', [\App\Http\Controllers\Instructor\CourseManagementController::class, 'approveAiMarks'])->name('instructor.courses.submissions.ai-approve');

        Route::get(
            '/{course}/submissions/download',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'downloadSubmissions']
        )->name('instructor.courses.submissions.download');

        Route::get(
            '/{course}/submissions/{attempt}/file',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'downloadSubmissionFile']
        )->name('instructor.courses.submissions.file');

        Route::post(
            '/{course}/extension-requests/{extensionRequest}/approve',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'approveExtension']
        )->name('instructor.courses.extension-requests.approve');

        Route::post(
            '/{course}/extension-requests/{extensionRequest}/reject',
            [\App\Http\Controllers\Instructor\CourseManagementController::class,'rejectExtension']
        )->name('instructor.courses.extension-requests.reject');
    });

/*
|--------------------------------------------------------------------------
| Instructor / Trainer Course Management Extensions
|--------------------------------------------------------------------------
*/
Route::middleware([
        'auth',
        'staff',
        'role:instructor,trainer,administrator,super-administrator,super-admin',
    ])
    ->prefix('instructor/courses')
    ->name('instructor.courses.')
    ->group(function () {
        Route::put('/{course}/modules/{module}', [
            \App\Http\Controllers\Instructor\CourseManagementController::class,
            'updateModule',
        ])->name('modules.update');

        Route::put('/{course}/modules/{module}/lessons/{lesson}', [
            \App\Http\Controllers\Instructor\CourseManagementController::class,
            'updateLesson',
        ])->name('lessons.update');

        Route::put('/{course}/assessments/{assessment}', [
            \App\Http\Controllers\Instructor\CourseManagementController::class,
            'updateAssessment',
        ])->name('assessments.update');

        Route::post('/{course}/assessments/{assessment}/publish', [
            \App\Http\Controllers\Instructor\CourseManagementController::class,
            'publishAssessment',
        ])->name('assessments.publish');

        Route::delete('/{course}/assessments/{assessment}', [
            \App\Http\Controllers\Instructor\CourseManagementController::class,
            'destroyAssessment',
        ])->name('assessments.destroy');

        Route::get('/{course}/participants/{enrolment}/progress', [
            \App\Http\Controllers\Instructor\CourseManagementController::class,
            'participantProgress',
        ])->name('participants.progress');

        Route::get('/{course}/progress.csv', [
            \App\Http\Controllers\Instructor\CourseManagementController::class,
            'exportProgress',
        ])->name('progress.export');
    });

if (! \Illuminate\Support\Facades\Route::has('offline')) {
    Route::view('/offline', 'offline')->name('offline');
}

require __DIR__ . '/workspaces.php';
require __DIR__ . '/hr.php';

/*
|--------------------------------------------------------------------------
| Certificate recommendations
|--------------------------------------------------------------------------
|
| Instructors, trainers and programme staff recommend participants for course
| or event certificates; administrators approve (issuing them) or reject.
| Finer access rules live in CertificateRecommendationService.
|
*/

// Staff view of participants' certificates (issued, or a draft preview of a
// recommendation). Access is checked per certificate in the controller.
Route::middleware(['auth', 'staff'])->prefix('certificates/staff')->name('certificates.staff.')->group(function () {
    Route::get('/recommendations/{recommendation}', [\App\Http\Controllers\Certificates\StaffCertificateController::class, 'recommendation'])
        ->name('recommendation');
    Route::get('/{type}/{id}', [\App\Http\Controllers\Certificates\StaffCertificateController::class, 'show'])
        ->where('type', 'course|event')->whereNumber('id')->name('show');
});

Route::middleware(['auth', 'staff', 'role:'.implode(',', array_merge(
        \App\Services\CertificateRecommendationService::RECOMMENDER_ROLES,
        \App\Services\CertificateRecommendationService::APPROVER_ROLES,
    ))])
    ->prefix('certificates/recommendations')
    ->name('certificates.recommendations.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Certificates\CertificateRecommendationController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\Certificates\CertificateRecommendationController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Certificates\CertificateRecommendationController::class, 'store'])->name('store');
        Route::delete('/bulk-delete', [\App\Http\Controllers\Certificates\CertificateRecommendationController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::post('/review', [\App\Http\Controllers\Certificates\CertificateRecommendationController::class, 'review'])->name('review');
    });

Route::middleware(['auth'])->group(function () {
    Route::get('/my-certificates', [CertificateController::class, 'index'])->name('certificates.mine');
    Route::get('/my-certificates/{certificate}/download', [CertificateController::class, 'download'])->name('certificates.download');
    Route::prefix('my-certificates/files')->where(['type'=>'course|event','id'=>'[0-9]+'])->group(function () {
        Route::get('/{type}/{id}/preview', [\App\Http\Controllers\Learning\ParticipantCertificateController::class, 'preview'])->name('certificates.file.preview');
        Route::get('/{type}/{id}/download', [\App\Http\Controllers\Learning\ParticipantCertificateController::class, 'download'])->name('certificates.file.download');
        Route::post('/{type}/{id}/share', [\App\Http\Controllers\Learning\ParticipantCertificateController::class, 'share'])->name('certificates.file.share');
    });
});

// Opens the website from the mobile app, already signed in (one-time, two-minute signed link).
Route::get('/mobile/handoff', \App\Http\Controllers\Auth\MobileHandoffController::class)
    ->middleware('throttle:30,1')
    ->name('mobile.handoff');

// Payroll: prepared by HR, then accepted (or returned) by finance. Confidential: see App\Support\PayrollAccess.
Route::prefix('admin/payroll')->name('admin.payroll.')->middleware(['auth', 'staff'])->controller(\App\Http\Controllers\Admin\PayrollController::class)->group(function () {
    Route::middleware('permission:'.implode('|', \App\Support\PayrollAccess::VIEW))->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{run}', 'show')->name('show');
    });
    Route::middleware('permission:payroll.prepare')->group(function () {
        Route::post('/', 'store')->name('store');
        Route::delete('/{run}', 'destroy')->name('destroy');
        Route::post('/{run}/submit', 'submit')->name('submit');
        Route::post('/{run}/refresh', 'refresh')->name('refresh');
        Route::post('/{run}/items', 'addItems')->name('items.store');
        Route::put('/{run}/items/{item}', 'updateItem')->name('items.update');
        Route::delete('/{run}/items/{item}', 'destroyItem')->name('items.destroy');
    });
    Route::middleware('permission:finance.manage')->group(function () {
        Route::post('/{run}/return', 'returnToHr')->name('return');
        Route::post('/{run}/accept', 'accept')->name('accept');
    });
});

// Finance: budget lines for every activity, requisitions and payment vouchers.
Route::prefix('admin/finance')->name('admin.finance.')->middleware(['auth', 'staff'])->group(function () {
    $view = 'permission:finance.view|finance.manage|finance.approve';
    Route::controller(\App\Http\Controllers\Admin\Finance\BudgetLineController::class)->prefix('budget-lines')->name('budget-lines.')->group(function () use ($view) {
        Route::get('/', 'index')->middleware($view)->name('index');
        Route::post('/', 'store')->middleware('permission:finance.manage')->name('store');
        Route::post('/many', 'storeMany')->middleware('permission:finance.manage')->name('store-many');
        Route::get('/import-template', 'importTemplate')->middleware('permission:finance.manage')->name('import-template');
        Route::post('/import', 'import')->middleware('permission:finance.manage')->name('import');
        Route::put('/{budgetLine}', 'update')->middleware('permission:finance.manage')->name('update');
        Route::delete('/{budgetLine}', 'destroy')->middleware('permission:finance.manage')->name('destroy');
    });
    Route::controller(\App\Http\Controllers\Admin\Finance\RequisitionController::class)->prefix('requisitions')->name('requisitions.')->group(function () use ($view) {
        Route::get('/', 'index')->middleware($view)->name('index');
        Route::post('/', 'store')->middleware('permission:finance.manage')->name('store');
        Route::post('/{requisition}/decide', 'decide')->middleware('permission:finance.manage|finance.approve')->name('decide');
        // The requester or finance viewers (checked in the controller).
        Route::get('/{requisition}/pdf', 'pdf')->name('pdf');
    });
    Route::controller(\App\Http\Controllers\Admin\Finance\PaymentVoucherController::class)->prefix('vouchers')->name('vouchers.')->group(function () use ($view) {
        Route::get('/', 'index')->middleware($view)->name('index');
        Route::post('/', 'store')->middleware('permission:finance.manage')->name('store');
        Route::post('/{voucher}/approve', 'approve')->middleware('permission:finance.approve')->name('approve');
        Route::post('/{voucher}/pay', 'pay')->middleware('permission:finance.manage')->name('pay');
        Route::post('/{voucher}/proof', 'proof')->middleware('permission:finance.manage')->name('proof');
        Route::post('/{voucher}/cancel', 'cancel')->middleware('permission:finance.manage|finance.approve')->name('cancel');
        Route::get('/{voucher}/pdf', 'pdf')->middleware($view)->name('pdf');
    });
    Route::controller(\App\Http\Controllers\Admin\Finance\ReconciliationController::class)->prefix('reconciliations')->name('reconciliations.')->group(function () use ($view) {
        Route::get('/', 'index')->middleware($view)->name('index');
        Route::post('/', 'store')->middleware('permission:finance.manage')->name('store');
        Route::get('/{reconciliation}', 'show')->middleware($view)->name('show');
        Route::put('/{reconciliation}', 'update')->middleware('permission:finance.manage')->name('update');
        Route::post('/{reconciliation}/complete', 'complete')->middleware('permission:finance.approve')->name('complete');
        Route::delete('/{reconciliation}', 'destroy')->middleware('permission:finance.manage')->name('destroy');
    });
    Route::get('/reports/{report}', [\App\Http\Controllers\Admin\Finance\FinanceReportController::class, 'monthly'])
        ->whereIn('report', array_keys(\App\Services\Finance\MonthlyReports::REPORTS))->middleware($view)->name('reports.monthly');
    Route::get('/reports/budget-vs-actual', [\App\Http\Controllers\Admin\Finance\FinanceReportController::class, 'budgetVsActual'])->middleware($view)->name('reports.budget-vs-actual');
    Route::controller(\App\Http\Controllers\Admin\Finance\ConceptNoteController::class)->prefix('concept-notes')->name('concept-notes.')->group(function () {
        $see = 'permission:concept_notes.approve|finance.view|finance.manage|finance.approve';
        Route::get('/', 'index')->middleware($see)->name('index');
        // Procurement opens approved notes only (checked in the controller).
        Route::get('/{conceptNote}', 'show')->middleware($see.'|procurement.view')->name('show');
        Route::get('/{conceptNote}/pdf', 'pdf')->middleware($see.'|procurement.view')->name('pdf');
        Route::post('/{conceptNote}/decide', 'decide')->middleware('permission:concept_notes.approve')->name('decide');
        Route::post('/{conceptNote}/add-to-budget', 'addToBudget')->middleware('permission:finance.manage')->name('add-to-budget');
    });
    // Staff refunds: Finance and the Executive Director (App\Support\FinanceRoles, checked in the controller).
    Route::controller(\App\Http\Controllers\Admin\Finance\RefundController::class)->prefix('refunds')->name('refunds.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{refund}', 'show')->whereNumber('refund')->name('show');
        Route::post('/receipts/{receipt}/verify', 'verify')->name('receipts.verify');
        Route::post('/{refund}/justify', 'justify')->whereNumber('refund')->name('justify');
        Route::post('/{refund}/pay', 'pay')->whereNumber('refund')->middleware('throttle:20,1,refund-pay')->name('pay');
        Route::post('/payments/{voucher}/reverse', 'reverse')->name('reverse');
    });
    // Acknowledgement forms: finance, or the staff member who received the advance (checked in the controller).
    Route::controller(\App\Http\Controllers\Admin\Finance\AcknowledgementController::class)->prefix('acknowledgements')->name('acknowledgements.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/blank-form', 'blank')->name('blank');
        Route::post('/', 'store')->name('store');
        Route::get('/requisition/{requisition}/forms', 'batch')->name('batch');
        Route::post('/{acknowledgement}/upload', 'upload')->name('upload');
        Route::post('/{acknowledgement}/check', 'check')->name('check');
        Route::get('/{acknowledgement}/pdf', 'pdf')->name('pdf');
        Route::get('/{acknowledgement}/signed', 'document')->name('document');
        Route::delete('/{acknowledgement}', 'destroy')->name('destroy');
    });
});

// Accountant, Head of Finance and Executive Director steps, and their confidential discussion.
Route::prefix('admin/authorizations')->name('admin.authorizations.')->middleware(['auth', 'staff'])->controller(\App\Http\Controllers\Admin\AuthorizationController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/settings', 'settings')->name('settings');
    Route::post('/settings', 'saveSettings')->name('settings.save');
    Route::get('/purchase-requests/{purchaseRequest}', 'purchase')->name('purchase');
    Route::get('/discussion/{comment}/{file}', 'discussionFile')->whereNumber('file')->name('discussion.file');
    Route::post('/{kind}/{id}/decide', 'decide')->whereNumber('id')->name('decide');
    Route::post('/{kind}/{id}/discuss', 'discuss')->whereNumber('id')->middleware('throttle:30,1,finance-discussion')->name('discuss');
});

// Staff refunds: every staff member, own claims only.
Route::prefix('staff/refunds')->name('staff.refunds.')->middleware(['auth', 'staff'])->controller(\App\Http\Controllers\Staff\StaffRefundController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/new', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('/receipts/{receipt}', 'receipt')->name('receipts.file');
    Route::delete('/receipts/{receipt}', 'detach')->name('receipts.destroy');
    Route::get('/payments/{voucher}/proof/{file}', 'proof')->whereNumber('file')->name('proof');
    Route::get('/{refund}', 'show')->whereNumber('refund')->name('show');
    Route::get('/{refund}/edit', 'edit')->whereNumber('refund')->name('edit');
    Route::put('/{refund}', 'update')->whereNumber('refund')->name('update');
    Route::delete('/{refund}', 'destroy')->whereNumber('refund')->name('destroy');
    Route::post('/{refund}/receipts', 'attach')->whereNumber('refund')->middleware('throttle:60,1,refund-receipts')->name('receipts.store');
    Route::post('/{refund}/submit', 'submit')->whereNumber('refund')->name('submit');
});

// Staff attendance: own record for everyone, the rest by App\Support\AttendanceAccess (checked in the controllers).
Route::prefix('staff/attendance')->name('staff.attendance.')->middleware(['auth', 'staff'])->controller(\App\Http\Controllers\Staff\StaffAttendanceController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::post('/corrections', 'store')->name('corrections.store')->middleware('throttle:20,1');
});
Route::prefix('admin/hr/attendance')->name('admin.hr.attendance.')->middleware(['auth', 'staff'])->group(function () {
    Route::controller(\App\Http\Controllers\Admin\HR\AttendanceImportController::class)->group(function () {
        Route::get('/summary', 'summary')->name('summary');
        Route::get('/weekly', 'weekly')->name('weekly');
        Route::get('/imports', 'index')->name('imports');
        Route::get('/imports/template', 'template')->name('imports.template');
        Route::post('/imports', 'store')->name('imports.store')->middleware('throttle:20,1');
        Route::get('/imports/{import}', 'show')->name('imports.show')->whereNumber('import');
        Route::post('/imports/{import}/preview', 'preview')->name('imports.preview');
        Route::post('/imports/{import}/commit', 'commit')->name('imports.commit');
        Route::post('/imports/{import}/import-now', 'importNow')->name('imports.now');
        Route::delete('/imports/{import}', 'destroy')->name('imports.destroy')->whereNumber('import');
        Route::delete('/imports/selected', 'destroySelected')->name('imports.destroy-selected');
        Route::delete('/numbers/selected', 'destroyNumbers')->name('numbers.destroy-selected');
        Route::delete('/imports', 'destroyAll')->name('imports.destroy-all');
        Route::get('/numbers', 'numbers')->name('numbers');
        Route::delete('/numbers', 'destroyNumber')->name('numbers.destroy');
        Route::delete('/people/{employee}', 'destroyPerson')->name('people.destroy');
        Route::post('/numbers', 'match')->name('numbers.match');
        Route::post('/numbers/all', 'matchAll')->name('numbers.match-all');
        Route::delete('/numbers/{identity}', 'unmatch')->name('numbers.unmatch')->whereNumber('identity');
    });
    Route::controller(\App\Http\Controllers\Admin\HR\AttendanceSettingsController::class)->prefix('settings')->group(function () {
        Route::get('/', 'index')->name('settings');
        Route::post('/rules', 'rules')->name('settings.rules');
        Route::post('/schedules/{schedule?}', 'schedule')->name('settings.schedule')->whereNumber('schedule');
        Route::delete('/schedules/{schedule}', 'destroySchedule')->name('settings.schedule.destroy');
        Route::post('/assignments', 'assign')->name('settings.assign');
        Route::delete('/assignments/{assignment}', 'unassign')->name('settings.unassign');
    });
    Route::controller(\App\Http\Controllers\Admin\HR\AttendanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/reports', 'prepare')->name('reports.prepare')->middleware('throttle:20,1');
        Route::get('/reports/{report}', 'show')->name('reports.show');
        Route::post('/reports/{report}/verify', 'verify')->name('reports.verify');
        Route::post('/reports/{report}/release', 'release')->name('reports.release');
        Route::get('/staff/{employee}', 'person')->name('person');
        Route::post('/staff/{employee}/days', 'adjust')->name('person.adjust');
        Route::delete('/days/{adjustment}', 'revoke')->name('person.revoke');
        Route::get('/corrections', 'corrections')->name('corrections');
        Route::post('/corrections/{correction}', 'decide')->name('corrections.decide');
        Route::post('/messages/{advisory}', 'advisory')->name('messages.update');
    });
});
