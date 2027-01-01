<?php

use App\Http\Controllers\Admin\DataImportCentreController;
use App\Http\Controllers\Admin\Reports\TrackingReportsController;
use App\Http\Controllers\Admin\WorkspaceController;
use App\Http\Controllers\HR\AppraisalWorkspaceController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/staff/performance', [AppraisalWorkspaceController::class, 'index'])
        ->name('staff.performance.index');

    Route::get('/staff/performance/{appraisal}', [AppraisalWorkspaceController::class, 'show'])
        ->name('staff.performance.show');

    Route::put('/staff/performance/{appraisal}/employee', [AppraisalWorkspaceController::class, 'saveEmployee'])
        ->name('staff.performance.employee.save');

    Route::post('/staff/performance/{appraisal}/submit', [AppraisalWorkspaceController::class, 'submitEmployee'])
        ->name('staff.performance.employee.submit');

    Route::put('/staff/performance/{appraisal}/supervisor', [AppraisalWorkspaceController::class, 'saveSupervisor'])
        ->name('staff.performance.supervisor.save');

    Route::post('/staff/performance/{appraisal}/return', [AppraisalWorkspaceController::class, 'returnForRevision'])
        ->name('staff.performance.return');

    Route::post('/staff/performance/{appraisal}/review-complete', [AppraisalWorkspaceController::class, 'reviewComplete'])
        ->name('staff.performance.review.complete');

    Route::put('/staff/performance/{appraisal}/meeting', [AppraisalWorkspaceController::class, 'saveMeeting'])
        ->name('staff.performance.meeting.save');

    Route::post('/staff/performance/{appraisal}/employee-confirm', [AppraisalWorkspaceController::class, 'employeeConfirm'])
        ->name('staff.performance.employee.confirm');

    Route::post('/staff/performance/{appraisal}/supervisor-confirm', [AppraisalWorkspaceController::class, 'supervisorConfirm'])
        ->name('staff.performance.supervisor.confirm');
});

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'staff'])
    ->group(function () {
        Route::get('/workspace/learning', [WorkspaceController::class, 'learning'])->name('workspace.learning');
        Route::get('/learning/dashboard', [\App\Http\Controllers\Admin\LearningDashboardController::class, 'index'])->name('learning.dashboard');
        Route::get('/workspace/planning-meal', [WorkspaceController::class, 'planningMeal'])->name('workspace.planning-meal');
        Route::get('/workspace/mentorship', [WorkspaceController::class, 'mentorship'])->name('workspace.mentorship');
        Route::get('/workspace/jobs', [WorkspaceController::class, 'jobs'])->name('workspace.jobs');
        Route::get('/workspace/reports', [WorkspaceController::class, 'reports'])->name('workspace.reports');

        Route::get('/import-centre', [DataImportCentreController::class, 'index'])->name('import-centre.index')->middleware('permission:settings.manage');
        Route::get('/import-centre/template/{m}', [DataImportCentreController::class, 'template'])->name('import-centre.template')->middleware('permission:settings.manage');
        Route::post('/import-centre/upload', [DataImportCentreController::class, 'upload'])->name('import-centre.upload')->middleware('permission:settings.manage');
        Route::get('/import-centre/{dataImport}/preview', [DataImportCentreController::class, 'preview'])->name('import-centre.preview')->middleware('permission:settings.manage');

        Route::get('/reports/mentorship-tracking', [TrackingReportsController::class, 'mentorship'])
            ->name('reports.mentorship-tracking');

        Route::get('/reports/jobs-tracking', [TrackingReportsController::class, 'jobs'])
            ->name('reports.jobs-tracking');
    });

/*
|--------------------------------------------------------------------------
| Staff tasks
|--------------------------------------------------------------------------
|
| Personal daily / weekly / past task tracking for staff, linked to the KPIs
| in their appraisal. Supervisors can assign to and follow their team.
|
*/

Route::middleware(['auth', 'staff'])
    ->prefix('staff/tasks')
    ->name('staff.tasks.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Staff\StaffTaskController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Staff\StaffTaskController::class, 'store'])->name('store');
        Route::get('/weekly-report', [\App\Http\Controllers\Staff\StaffTaskController::class, 'weeklyReport'])->name('weekly-report');
        Route::post('/move-pending', [\App\Http\Controllers\Staff\StaffTaskController::class, 'moveAllPending'])->name('move-pending');
        Route::post('/import', [\App\Http\Controllers\Staff\MondayImportController::class, 'upload'])->middleware('throttle:20,1')->name('import.upload');
        Route::get('/import/{token}', [\App\Http\Controllers\Staff\MondayImportController::class, 'preview'])->name('import.preview');
        Route::post('/import/{token}', [\App\Http\Controllers\Staff\MondayImportController::class, 'import'])->middleware('throttle:20,1')->name('import.store');
        Route::post('/{task}/move', [\App\Http\Controllers\Staff\StaffTaskController::class, 'moveToNextDay'])->name('move');
        Route::put('/{task}', [\App\Http\Controllers\Staff\StaffTaskController::class, 'update'])->name('update');
        Route::patch('/{task}/complete', [\App\Http\Controllers\Staff\StaffTaskController::class, 'complete'])->name('complete');
        Route::delete('/{task}', [\App\Http\Controllers\Staff\StaffTaskController::class, 'destroy'])->name('destroy');
    });

// Weekly work plan and report, built from tasks. Who reads one: App\Services\WeeklyReportService.
Route::middleware(['auth', 'staff'])->controller(\App\Http\Controllers\Staff\WeeklyReportController::class)
    ->prefix('staff/weekly-reports')->name('staff.weekly.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/', 'save')->middleware('throttle:60,1')->name('save');
        Route::get('/team', 'team')->name('team');
        Route::get('/status', 'status')->name('status');
        Route::get('/evidence/{item}', 'evidence')->whereNumber('item')->name('evidence');
        Route::get('/{report}', 'show')->whereNumber('report')->name('show');
        Route::get('/{report}/pdf', 'pdf')->whereNumber('report')->name('pdf');
        Route::post('/{report}/withdraw', 'withdraw')->whereNumber('report')->name('withdraw');
        Route::post('/{report}/review', 'review')->whereNumber('report')->name('review');
    });

// Contract KPIs: set per employment contract, approved by the supervisor, used each quarter.
Route::middleware(['auth', 'staff'])
    ->prefix('staff/kpis')
    ->name('staff.kpis.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Staff\StaffKpiController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Staff\StaffKpiController::class, 'store'])->name('store');
        Route::post('/submit', [\App\Http\Controllers\Staff\StaffKpiController::class, 'submit'])->name('submit');
        Route::post('/review/{employee}', [\App\Http\Controllers\Staff\StaffKpiController::class, 'review'])->name('review');
        // The Board Chair reads and approves the Executive Director's KPIs.
        Route::get('/executive', \App\Http\Controllers\Staff\ExecutiveKpiController::class)->name('executive');
        // Supervisors (their team), HR and administrators (all staff) set KPIs for others.
        Route::get('/staff', [\App\Http\Controllers\Staff\StaffKpiManagementController::class, 'index'])->name('staff.index');
        Route::get('/staff/{employee}', [\App\Http\Controllers\Staff\StaffKpiManagementController::class, 'show'])->whereNumber('employee')->name('staff.show');
        Route::post('/staff/{employee}', [\App\Http\Controllers\Staff\StaffKpiManagementController::class, 'store'])->whereNumber('employee')->name('staff.store');
        Route::put('/staff/kpi/{kpi}', [\App\Http\Controllers\Staff\StaffKpiManagementController::class, 'update'])->name('staff.update');
        Route::delete('/staff/kpi/{kpi}', [\App\Http\Controllers\Staff\StaffKpiManagementController::class, 'destroy'])->name('staff.destroy');
        Route::put('/{kpi}/target', [\App\Http\Controllers\Staff\StaffKpiController::class, 'updateStaffTarget'])->name('target.update');
        Route::post('/quarters/{cycle}/start', [\App\Http\Controllers\Staff\StaffKpiController::class, 'startQuarter'])->name('quarters.start');
        Route::post('/appraisals/{appraisal}/import', [\App\Http\Controllers\Staff\StaffKpiController::class, 'import'])->name('appraisals.import');
        Route::put('/{kpi}', [\App\Http\Controllers\Staff\StaffKpiController::class, 'update'])->name('update');
        Route::delete('/{kpi}', [\App\Http\Controllers\Staff\StaffKpiController::class, 'destroy'])->name('destroy');
    });

// Who reports to whom, for all staff.
Route::middleware(['auth', 'staff'])->get('/staff/org-chart', \App\Http\Controllers\Staff\OrgChartController::class)->name('staff.org-chart');
Route::middleware(['auth', 'staff'])->get('/staff/org-chart/print', [\App\Http\Controllers\Staff\OrgChartController::class, 'print'])->name('staff.org-chart.print');
Route::middleware(['auth', 'staff'])->get('/staff/org-chart/pdf', [\App\Http\Controllers\Staff\OrgChartController::class, 'pdf'])->name('staff.org-chart.pdf');

// Staff self-service purchase requests: any staff member raises and tracks their own.
Route::middleware(['auth', 'staff'])
    ->prefix('staff/purchase-requests')
    ->name('staff.purchase-requests.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Staff\StaffPurchaseRequestController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Staff\StaffPurchaseRequestController::class, 'store'])->name('store');
        Route::get('/{purchaseRequest}', [\App\Http\Controllers\Staff\StaffPurchaseRequestController::class, 'show'])->name('show');
        Route::get('/{purchaseRequest}/edit', [\App\Http\Controllers\Staff\StaffPurchaseRequestController::class, 'edit'])->name('edit');
        Route::put('/{purchaseRequest}', [\App\Http\Controllers\Staff\StaffPurchaseRequestController::class, 'update'])->name('update');
        Route::post('/{purchaseRequest}/submit', [\App\Http\Controllers\Staff\StaffPurchaseRequestController::class, 'submit'])->name('submit');
        Route::delete('/{purchaseRequest}', [\App\Http\Controllers\Staff\StaffPurchaseRequestController::class, 'destroy'])->name('destroy');
    });

// Quotation evaluation committees: staff score the quotations they were invited to evaluate.
Route::middleware(['auth', 'staff'])
    ->prefix('staff/evaluations')
    ->name('staff.evaluations.')
    ->controller(\App\Http\Controllers\Staff\StaffEvaluationController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{evaluator}', 'show')->name('show');
        Route::post('/{evaluator}', 'save')->name('save');
        Route::post('/{evaluator}/sign', 'signSubmitted')->name('sign');
        Route::get('/{evaluator}/report', 'report')->name('report');
    });

// Concept notes in the WITU format.
Route::middleware(['auth', 'staff'])
    ->prefix('staff/concept-notes')
    ->name('staff.concept-notes.')
    ->controller(\App\Http\Controllers\Staff\StaffConceptNoteController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{conceptNote}', 'show')->name('show');
        Route::get('/{conceptNote}/edit', 'edit')->name('edit');
        Route::put('/{conceptNote}', 'update')->name('update');
        Route::delete('/{conceptNote}', 'destroy')->name('destroy');
        Route::get('/{conceptNote}/pdf', 'pdf')->name('pdf');
        Route::post('/{conceptNote}/requisition', 'requisition')->name('requisition');
    });

// Staff self-service finance requisitions.
Route::middleware(['auth', 'staff'])
    ->prefix('staff/requisitions')
    ->name('staff.requisitions.')
    ->controller(\App\Http\Controllers\Staff\StaffRequisitionController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::post('/{requisition}/submit', 'submit')->name('submit');
        Route::delete('/{requisition}', 'destroy')->name('destroy');
    });

// Department document libraries (SharePoint-style): sites, folders, versions and sharing.
// Access is checked per item in the controller (membership, headship, shares).
Route::middleware(['auth', 'staff'])
    ->prefix('staff/documents')
    ->name('staff.documents.')
    ->controller(\App\Http\Controllers\Staff\DocumentLibraryController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/shared', 'shared')->name('shared');
        Route::get('/picker', 'picker')->name('picker');
        Route::get('/sites/{department}', 'library')->name('library');
        Route::post('/sites/{department}/folders', 'storeFolder')->name('folders.store');
        Route::post('/sites/{department}/files', 'upload')->middleware('throttle:30,1')->name('upload');
        Route::post('/sites/{department}/bulk', 'bulk')->name('bulk');
        Route::get('/sites/{department}/recycle-bin', 'recycleBin')->name('recycle-bin');
        Route::delete('/sites/{department}/recycle-bin', 'emptyRecycleBin')->name('recycle-bin.empty');
        Route::post('/recycle-bin/{type}/{id}/restore', 'restore')->whereIn('type', ['folder', 'file'])->whereNumber('id')->name('recycle-bin.restore');
        Route::delete('/recycle-bin/{type}/{id}', 'purge')->whereIn('type', ['folder', 'file'])->whereNumber('id')->name('recycle-bin.purge');
        Route::get('/files/{file}', 'open')->name('open');
        Route::get('/files/{file}/download', 'download')->name('download');
        Route::get('/files/{file}/desktop', 'openInDesktop')->name('desktop');
        Route::post('/files/{file}/versions', 'uploadVersion')->name('versions.store');
        Route::get('/versions/{version}/download', 'downloadVersion')->name('versions.download');
        Route::post('/versions/{version}/restore', 'restoreVersion')->name('versions.restore');
        Route::put('/items/{type}/{id}', 'rename')->whereIn('type', ['folder', 'file'])->whereNumber('id')->name('rename');
        Route::delete('/items/{type}/{id}', 'destroy')->whereIn('type', ['folder', 'file'])->whereNumber('id')->name('destroy');
        Route::post('/items/{type}/{id}/share', 'share')->whereIn('type', ['site', 'folder', 'file'])->whereNumber('id')->name('share');
        Route::put('/shares/{share}', 'updateShare')->name('shares.update');
        Route::delete('/shares/{share}', 'removeShare')->name('shares.destroy');
    });

// Exit clearances: department heads and the Programs Lead sign, in turn, for staff who are leaving.
Route::middleware(['auth', 'staff'])
    ->prefix('staff/exit-clearances')
    ->name('staff.exit-clearances.')
    ->controller(\App\Http\Controllers\Staff\ExitClearanceController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/{clearance}/sign', 'sign')->name('sign');
        Route::post('/{clearance}/flag', 'flag')->name('flag');
    });

// Staff complaints to HR or the Executive Director (access checked in the controller).
Route::middleware(['auth', 'staff'])
    ->prefix('staff/complaints')
    ->name('staff.complaints.')
    ->controller(\App\Http\Controllers\Staff\StaffComplaintController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        Route::get('/inbox', 'inbox')->name('inbox');
        Route::put('/{complaint}', 'respond')->name('respond');
        Route::get('/{complaint}/attachment', 'attachment')->name('attachment');
    });

// Staff Help & Support: every staff member raises IT / general help requests and tracks their own.
Route::middleware(['auth', 'staff'])
    ->prefix('staff/support')
    ->name('staff.support.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\Staff\StaffSupportController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\Staff\StaffSupportController::class, 'store'])->middleware('throttle:10,1,support-tickets')->name('store');
    });

// E-signatures (My Work): send PDFs to reviewers and approvers and sign what is waiting.
// Access is checked per request in the controller (sender and recipients only).
Route::middleware(['auth', 'staff'])
    ->prefix('staff/signatures')
    ->name('staff.signatures.')
    ->controller(\App\Http\Controllers\Staff\SignatureRequestController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::delete('/saved-signature', 'forgetSignature')->name('saved-signature.destroy');
        Route::get('/{signatureRequest}', 'show')->name('show');
        Route::get('/{signatureRequest}/document', 'document')->name('document');
        Route::post('/{signatureRequest}/sign', 'sign')->middleware('throttle:20,1')->name('sign');
        Route::post('/{signatureRequest}/decline', 'decline')->name('decline');
        Route::post('/{signatureRequest}/remind', 'remind')->middleware('throttle:10,1')->name('remind');
        Route::post('/{signatureRequest}/cancel', 'cancel')->name('cancel');
        Route::get('/{signatureRequest}/download', 'download')->name('download');
        Route::get('/{signatureRequest}/original', 'original')->name('original');
    });
