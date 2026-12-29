<?php

use App\Http\Controllers\AccessSupportController;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuditDocumentController;
use App\Http\Controllers\AuditFinanceController;
use App\Http\Controllers\AuditGanttShareController;
use App\Http\Controllers\AuditTypeController;
use App\Http\Controllers\BoardCollaborationController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Client\AuditController as ClientAuditController;
use App\Http\Controllers\Client\ChatController as ClientChatController;
use App\Http\Controllers\Client\DashboardController as ClientDashboardController;
use App\Http\Controllers\Client\DocumentController as ClientDocumentController;
use App\Http\Controllers\Client\OfferController as ClientOfferController;
use App\Http\Controllers\Client\OfferRequestController as ClientOfferRequestController;
use App\Http\Controllers\Client\RegistrationController;
use App\Http\Controllers\Client\UserController as ClientUserController;
use App\Http\Controllers\ClientZoneController;
use App\Http\Controllers\CompanyContractController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CrmController;
use App\Http\Controllers\CrmTaskBulkController;
use App\Http\Controllers\CylinderController;
use App\Http\Controllers\CylinderImportController;
use App\Http\Controllers\CylinderInspectionSeriesController;
use App\Http\Controllers\CylinderProtocolController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DictationController;
use App\Http\Controllers\DocumentArchiveController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentLinkController;
use App\Http\Controllers\DocumentUserSharingController;
use App\Http\Controllers\EnergyPassportController;
use App\Http\Controllers\FormDraftController;
use App\Http\Controllers\GoogleCalendarController;
use App\Http\Controllers\HrAttendanceController;
use App\Http\Controllers\HrController;
use App\Http\Controllers\HrLeaveController;
use App\Http\Controllers\HrRouteController;
use App\Http\Controllers\HrTripController;
use App\Http\Controllers\HrVehicleController;
use App\Http\Controllers\HrVehicleLocationController;
use App\Http\Controllers\HrVehicleServiceController;
use App\Http\Controllers\ImportantContactController;
use App\Http\Controllers\InternalChatController;
use App\Http\Controllers\IsoContextReviewController;
use App\Http\Controllers\IsoDocumentCopyController;
use App\Http\Controllers\IsoImplementationController;
use App\Http\Controllers\IsoPresentationController;
use App\Http\Controllers\IsoQuestionnairePreviewController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\OfferFormTemplateController;
use App\Http\Controllers\OfferRequestController;
use App\Http\Controllers\PriceCatalogController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDocumentController;
use App\Http\Controllers\ProjectDocumentFolderController;
use App\Http\Controllers\ProjectFinanceController;
use App\Http\Controllers\ProjectOfferRequirementController;
use App\Http\Controllers\ProjectProtocolController;
use App\Http\Controllers\ProjectRequirementController;
use App\Http\Controllers\ProjectScheduleController;
use App\Http\Controllers\ProjectWorkOrderController;
use App\Http\Controllers\PublicProjectDocumentFolderController;
use App\Http\Controllers\PublicSurveyController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\Settings;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupportMailTestController;
use App\Http\Controllers\TaskArchiveController;
use App\Http\Controllers\TaskDeletionController;
use App\Http\Controllers\UserPreviewController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingPageController::class, 'show'])->name('home');
Route::get('/app.webmanifest', [PwaController::class, 'manifest'])->name('pwa.manifest');
Route::get('/pwa/icon/{size}.png', [PwaController::class, 'icon'])->where('size', '32|180|192|512')->name('pwa.icon');
Route::get('/install', [PwaController::class, 'install'])->name('pwa.install');
Route::get('/pwa/open', [PwaController::class, 'open'])->middleware('auth')->name('pwa.open');
Route::post('/user-preview/{user}', [UserPreviewController::class, 'store'])->middleware(['auth', 'superadmin.only', 'throttle:10,1'])->name('user-preview.start');
Route::post('/user-preview-stop', [UserPreviewController::class, 'destroy'])->middleware('auth')->name('user-preview.stop');
Route::match(['get', 'post'], '/support/mail-test', SupportMailTestController::class)
    ->middleware(['signed', 'throttle:30,1'])->name('support.mail-test');
Route::middleware(['auth', 'throttle:60,1'])->prefix('form-drafts')->group(function () {
    Route::get('/{key}', [FormDraftController::class, 'show'])->where('key', '[a-f0-9]{64}')->name('form-drafts.show');
    Route::put('/{key}', [FormDraftController::class, 'update'])->where('key', '[a-f0-9]{64}')->name('form-drafts.update');
});
require __DIR__.'/iso-plant-profile.php';
require __DIR__.'/iso-factors.php';
require __DIR__.'/iso-stakeholders.php';
require __DIR__.'/iso-system.php';
require __DIR__.'/enms.php';
require __DIR__.'/warehouse.php';
require __DIR__.'/expenses.php';
require __DIR__.'/financial-plans.php';
require __DIR__.'/company-reliability.php';
require __DIR__.'/internal-applications.php';
require __DIR__.'/orders.php';
Route::prefix('dictation')->name('dictation.')->group(function () {
    Route::post('/', [DictationController::class, 'store'])->middleware(['throttle:10,1,dictation-minute:', 'throttle:120,60,dictation-hour:'])->name('store');
    Route::get('/{recording}', [DictationController::class, 'show'])->whereUuid('recording')->name('show');
    Route::delete('/{recording}', [DictationController::class, 'destroy'])->whereUuid('recording')->name('destroy');
});
Route::middleware(['auth', 'staff.role', 'app.module:audits', 'app.permission:audits.manage'])->group(function () {
    Route::get('/audits/{audit}/iso-context-review', [IsoContextReviewController::class, 'show'])->name('audits.iso-review.show');
    Route::post('/audits/{audit}/iso-context-review', [IsoContextReviewController::class, 'update'])->name('audits.iso-review.update');
    Route::post('/audits/{audit}/iso-context-review/export', [IsoContextReviewController::class, 'export'])->middleware('throttle:10,1')->name('audits.iso-review.export');
});
Route::get('/branding/logo', [BrandingController::class, 'logo'])->name('branding.logo');
Route::post('/access-support', AccessSupportController::class)
    ->middleware(['auth', 'throttle:5,1'])
    ->name('access-support.store');

Route::get('/rejestracja', [RegistrationController::class, 'showForm'])->name('register.client');
Route::post('/rejestracja', [RegistrationController::class, 'register'])->middleware('throttle:5,1')->name('register.client.store');

// Publiczna ankieta dla klienta końcowego (bez logowania, white-label)
Route::get('/f/{token}', [PublicSurveyController::class, 'show'])->middleware('app.module:audits')->name('public.survey.show');
Route::post('/f/{token}', [PublicSurveyController::class, 'submit'])->middleware(['app.module:audits', 'throttle:20,1'])->name('public.survey.submit');
Route::post('/f/{token}/pdf', [PublicSurveyController::class, 'pdf'])->middleware(['app.module:audits', 'throttle:10,1'])->name('public.survey.pdf');

Route::get('/companies', function () {
    return redirect()->route('crm.index');
})->middleware('app.module:crm');

Route::post('/companies/fetch-gus', [CompanyController::class, 'fetchGus'])
    ->middleware(['auth', 'staff.role', 'app.module:crm', 'app.permission:crm.companies.manage'])
    ->name('companies.fetchGus');
Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])
    ->middleware(['auth', 'staff.role', 'app.module:crm', 'app.permission:crm.companies.manage'])
    ->name('companies.destroy');
Route::post('/companies/{company}/restore', [CompanyController::class, 'restore'])
    ->middleware(['auth', 'staff.role', 'app.module:crm', 'app.permission:crm.companies.manage'])
    ->name('companies.restore');

Route::get('/dashboard', [DashboardController::class, 'index'])->middleware(['auth', 'staff.role', 'app.module:dashboard'])->name('dashboard');
Route::prefix('cylinders')->name('cylinders.')->middleware(['auth', 'staff.role', 'app.module:cylinders'])->group(function () {
    Route::get('/', [CylinderController::class, 'index'])->name('index');
    Route::prefix('import')->name('import.')->middleware('app.permission:cylinders.manage')->group(function () {
        Route::get('/', [CylinderImportController::class, 'create'])->name('create');
        Route::get('/template', [CylinderImportController::class, 'template'])->name('template');
        Route::post('/preview', [CylinderImportController::class, 'preview'])->name('preview');
        Route::get('/{token}', [CylinderImportController::class, 'show'])->name('show');
        Route::post('/{token}', [CylinderImportController::class, 'store'])->name('store');
    });
    Route::prefix('series')->name('series.')->middleware('app.permission:cylinders.manage')->group(function () {
        Route::get('/', [CylinderInspectionSeriesController::class, 'index'])->name('index');
        Route::get('/create', [CylinderInspectionSeriesController::class, 'create'])->name('create');
        Route::post('/', [CylinderInspectionSeriesController::class, 'store'])->name('store');
        Route::get('/{series}', [CylinderInspectionSeriesController::class, 'show'])->name('show');
        Route::get('/{series}/protocol/preview', [CylinderProtocolController::class, 'preview'])->name('protocol.preview');
        Route::get('/{series}/protocol/draft', [CylinderProtocolController::class, 'draft'])->name('protocol.draft');
        Route::post('/{series}/protocol', [CylinderProtocolController::class, 'issue'])->name('protocol.issue');
        Route::get('/{series}/protocol/pdf', [CylinderProtocolController::class, 'download'])->name('protocol.download');
        Route::get('/{series}/items/{item}', [CylinderInspectionSeriesController::class, 'inspect'])->name('inspect');
        Route::post('/{series}/items/{item}', [CylinderController::class, 'storeSeriesInspection'])->name('inspections.store');
        Route::patch('/{series}/complete', [CylinderInspectionSeriesController::class, 'complete'])->name('complete');
    });
    Route::get('/create', [CylinderController::class, 'create'])->middleware('app.permission:cylinders.manage')->name('create');
    Route::post('/', [CylinderController::class, 'store'])->middleware('app.permission:cylinders.manage')->name('store');
    Route::get('/{cylinder}', [CylinderController::class, 'show'])->name('show');
    Route::get('/{cylinder}/videos/{video}', [CylinderController::class, 'video'])->name('videos.show');
    Route::get('/{cylinder}/photo', [CylinderController::class, 'photo'])->name('photo');
    Route::get('/{cylinder}/inspections/{inspection}/media', [CylinderController::class, 'inspectionMedia'])->name('inspections.media');
    Route::get('/{cylinder}/inspections/{inspection}/photos/{photo}', [CylinderController::class, 'inspectionPhoto'])->name('inspections.photos.show');
    Route::post('/{cylinder}/photo', [CylinderController::class, 'storePhoto'])->middleware(['app.permission:cylinders.manage', 'throttle:10,1'])->name('photo.store');
    Route::get('/{cylinder}/inspections/{inspection}/edit', [CylinderController::class, 'editInspection'])->middleware('app.permission:cylinders.manage')->name('inspections.edit');
    Route::put('/{cylinder}/inspections/{inspection}', [CylinderController::class, 'updateInspection'])->middleware('app.permission:cylinders.manage')->name('inspections.update');
    Route::post('/{cylinder}/videos', [CylinderController::class, 'storeVideo'])->middleware(['app.permission:cylinders.manage', 'throttle:10,1'])->name('videos.store');
    Route::get('/{cylinder}/edit', [CylinderController::class, 'edit'])->middleware('app.permission:cylinders.manage')->name('edit');
    Route::put('/{cylinder}', [CylinderController::class, 'update'])->middleware('app.permission:cylinders.manage')->name('update');
    Route::patch('/{cylinder}/archive', [CylinderController::class, 'archive'])->middleware('app.permission:cylinders.manage')->name('archive');
    Route::post('/{cylinder}/inspections', [CylinderController::class, 'storeInspection'])->middleware('app.permission:cylinders.manage')->name('inspections.store');
});
Route::prefix('hr')->name('hr.')->middleware(['auth', 'staff.role', 'app.module:hr'])->group(function () {
    Route::get('/', [HrController::class, 'index'])->middleware('app.permission:hr.delegations.view,hr.leaves.view,hr.attendance.view,hr.leaves.accounting')->name('index');
    Route::post('/delegations', [HrTripController::class, 'storeTrip'])->middleware('app.permission:hr.delegations.view')->name('delegations.store');
    Route::put('/delegations/{trip}', [HrTripController::class, 'updateTrip'])->middleware('app.permission:hr.delegations.view')->name('delegations.update');
    Route::get('/delegations/{trip}/pdf', [HrTripController::class, 'tripPdf'])->middleware('app.permission:hr.delegations.view')->name('delegations.pdf');
    Route::get('/delegations/{trip}/preview', [HrTripController::class, 'showTrip'])->middleware('app.permission:hr.delegations.view')->name('delegations.show');
    Route::post('/route/calculate', [HrRouteController::class, 'calculateRoute'])->middleware('app.permission:hr.delegations.view')->name('route.calculate');
    Route::get('/places/autocomplete', [HrRouteController::class, 'autocompletePlaces'])->middleware(['app.permission:hr.delegations.view', 'throttle:30,1'])->name('places.autocomplete');
    Route::post('/vehicle-locations', [HrVehicleLocationController::class, 'store'])->middleware('app.permission:hr.delegations.view')->name('vehicle-locations.store');
    Route::put('/vehicle-locations/{location}', [HrVehicleLocationController::class, 'update'])->middleware('app.permission:hr.delegations.view')->name('vehicle-locations.update');
    Route::delete('/vehicle-locations/{location}', [HrVehicleLocationController::class, 'destroy'])->middleware('app.permission:hr.delegations.view')->name('vehicle-locations.destroy');
    Route::get('/settings', [HrController::class, 'settings'])->middleware('app.permission:hr.delegations.view,hr.leaves.view,hr.attendance.view,hr.leaves.accounting')->name('settings');
    Route::put('/settings', [HrController::class, 'updateSettings'])->middleware('app.permission:hr.delegations.view')->name('settings.update');
    Route::delete('/delegations/{trip}', [HrTripController::class, 'destroyTrip'])->middleware('app.permission:hr.delegations.view')->name('delegations.destroy');
    Route::post('/leaves/{leave}/decision', [HrLeaveController::class, 'decide'])->middleware('app.permission:hr.leaves.view')->name('leaves.decide');
    Route::post('/leaves', [HrLeaveController::class, 'storeLeave'])->middleware('app.permission:hr.leaves.view')->name('leaves.store');
    Route::put('/leaves/{leave}', [HrLeaveController::class, 'updateLeave'])->middleware('app.permission:hr.leaves.view')->name('leaves.update');
    Route::get('/leaves/{leave}/pdf', [HrLeaveController::class, 'leavePdf'])->middleware('app.permission:hr.leaves.view,hr.leaves.accounting')->name('leaves.pdf');
    Route::delete('/leaves/{leave}', [HrLeaveController::class, 'destroyLeave'])->middleware('app.permission:hr.leaves.view')->name('leaves.destroy');
    Route::get('/attendance/list', [HrAttendanceController::class, 'show'])->middleware('app.permission:hr.attendance.view')->name('attendance.show');
    Route::put('/attendance/settings/{user}', [HrAttendanceController::class, 'updateSettings'])->middleware('app.permission:hr.attendance.view')->name('attendance.settings');
    Route::get('/attendance/hours', [HrController::class, 'attendanceHours'])->middleware('app.permission:hr.attendance.view')->name('attendance.hours');
    Route::post('/attendance', [HrAttendanceController::class, 'storeAttendance'])->middleware('app.permission:hr.attendance.view')->name('attendance.store');
    Route::delete('/attendance/{attendance}', [HrAttendanceController::class, 'destroyAttendance'])->middleware('app.permission:hr.attendance.view')->name('attendance.destroy');
    Route::post('/vehicles', [HrVehicleController::class, 'storeVehicle'])->middleware('app.permission:hr.delegations.view')->name('vehicles.store');
    Route::put('/vehicles/columns', [HrVehicleController::class, 'columns'])->middleware('app.permission:hr.delegations.view')->name('vehicles.columns');
    Route::put('/vehicles/columns/{column}/responsibility', [HrVehicleController::class, 'responsibility'])->middleware('app.permission:hr.delegations.view')->name('vehicles.column-responsibility');
    Route::get('/vehicles/{vehicle}/locations', [HrVehicleController::class, 'locationPlan'])->middleware('app.permission:hr.delegations.view')->name('vehicles.location-plan');
    Route::put('/vehicles/{vehicle}/locations', [HrVehicleController::class, 'saveLocationPlan'])->middleware('app.permission:hr.delegations.view')->name('vehicles.location-plan.save');
    Route::patch('/vehicles/{vehicle}/location', [HrVehicleController::class, 'location'])->middleware('app.permission:hr.delegations.view')->name('vehicles.location');
    Route::get('/vehicles/{vehicle}/edit', [HrVehicleController::class, 'edit'])->middleware('app.permission:hr.delegations.view')->name('vehicles.edit');
    Route::get('/vehicles/{vehicle}/service-book', [HrVehicleServiceController::class, 'index'])->middleware('app.permission:hr.delegations.view')->name('vehicles.service.index');
    Route::post('/vehicles/{vehicle}/service-book', [HrVehicleServiceController::class, 'store'])->middleware('app.permission:hr.delegations.view')->name('vehicles.service.store');
    Route::delete('/vehicles/{vehicle}/service-book/{entry}', [HrVehicleServiceController::class, 'destroy'])->middleware('app.permission:hr.delegations.view')->name('vehicles.service.destroy');
    Route::put('/vehicles/{vehicle}', [HrVehicleController::class, 'update'])->middleware('app.permission:hr.delegations.view')->name('vehicles.update');
    Route::delete('/vehicles/{vehicle}', [HrVehicleController::class, 'destroyVehicle'])->middleware('app.permission:hr.delegations.view')->name('vehicles.destroy');
});
Route::patch('/dashboard/companies/order', [DashboardController::class, 'reorderCompanies'])
    ->middleware(['auth', 'staff.role', 'app.module:dashboard', 'app.permission:crm.companies.manage'])
    ->name('dashboard.companies.order');
Route::get('/calendar', [CalendarController::class, 'index'])
    ->middleware(['auth', 'staff.role', 'app.module:calendar', 'app.permission:calendar.view'])
    ->name('calendar.index');
Route::post('/calendar/entries', [CalendarController::class, 'store'])
    ->middleware(['auth', 'staff.role', 'app.module:calendar', 'app.permission:calendar.view'])
    ->name('calendar.store');

Route::middleware(['auth', 'staff.role', 'app.module:calendar', 'app.permission:calendar.view'])->prefix('calendar/google')->name('calendar.google.')->group(function () {
    Route::get('/', [GoogleCalendarController::class, 'index'])->name('index');
    Route::post('/connect', [GoogleCalendarController::class, 'connect'])->middleware('throttle:10,1')->name('connect');
    Route::get('/callback', [GoogleCalendarController::class, 'callback'])->middleware('throttle:10,1')->name('callback');
    Route::post('/items', [GoogleCalendarController::class, 'select'])->name('select');
    Route::post('/sync', [GoogleCalendarController::class, 'sync'])->middleware('throttle:3,1')->name('sync');
    Route::delete('/', [GoogleCalendarController::class, 'disconnect'])->name('disconnect');
});
Route::get('/lista-zmian', [ActivityLogController::class, 'index'])
    ->middleware(['auth', 'staff.role', 'app.permission:activity_log.view'])
    ->name('activity-log.index');

Route::prefix('client')->name('client.')->middleware(['auth', 'client.role', 'app.module:client_zone'])->group(function () {
    Route::get('/my-board', [App\Http\Controllers\Client\ProjectController::class, 'board'])->middleware('app.module:projects')->name('board');
    Route::get('/projects', [App\Http\Controllers\Client\ProjectController::class, 'index'])->middleware('app.module:projects')->name('projects.index');
    Route::get('/projects/{project}', [App\Http\Controllers\Client\ProjectController::class, 'show'])->middleware('app.module:projects')->name('projects.show');
    Route::get('/audits/{audit}/iso-context-review', [IsoContextReviewController::class, 'show'])->middleware('app.module:audits')->name('audits.iso-review.show');
    Route::post('/audits/{audit}/iso-context-review', [IsoContextReviewController::class, 'update'])->middleware('app.module:audits')->name('audits.iso-review.update');
    Route::post('/audits/{audit}/iso-context-review/export', [IsoContextReviewController::class, 'export'])->middleware(['app.module:audits', 'throttle:10,1'])->name('audits.iso-review.export');
    Route::get('/cylinders', [CylinderController::class, 'index'])->middleware('app.module:cylinders')->name('cylinders.index');
    Route::get('/cylinders/{cylinder}', [CylinderController::class, 'show'])->middleware('app.module:cylinders')->name('cylinders.show');
    Route::get('/cylinders/{cylinder}/videos/{video}', [CylinderController::class, 'video'])->middleware('app.module:cylinders')->name('cylinders.videos.show');
    Route::get('/cylinders/{cylinder}/photo', [CylinderController::class, 'photo'])->middleware('app.module:cylinders')->name('cylinders.photo');
    Route::get('/cylinders/{cylinder}/inspections/{inspection}/media', [CylinderController::class, 'inspectionMedia'])->middleware('app.module:cylinders')->name('cylinders.inspections.media');
    Route::get('/cylinders/{cylinder}/inspections/{inspection}/photos/{photo}', [CylinderController::class, 'inspectionPhoto'])->middleware('app.module:cylinders')->name('cylinders.inspections.photos.show');
    Route::get('/dashboard', [ClientDashboardController::class,    'index'])->name('dashboard');
    Route::get('/audits', [ClientAuditController::class, 'index'])->middleware('app.module:audits')->name('audits');
    Route::get('/audits/{audit}', [ClientAuditController::class, 'show'])->middleware('app.module:audits')->name('audits.show');
    Route::get('/audits/{audit}/presentations/{presentation}/slides/{slide}', [IsoPresentationController::class, 'auditSlide'])->whereNumber('slide')->middleware('app.module:audits')->name('audits.presentations.slide');
    Route::post('/audits/{audit}/iso50001/4-1/context', [IsoImplementationController::class, 'storeContextForClient'])->middleware('app.module:audits')->name('audits.iso50001.context.store');
    Route::get('/audits/{audit}/iso50001/4-1/context', [IsoImplementationController::class, 'contextScreenForClient'])->middleware('app.module:audits')->name('audits.iso50001.context.show');
    Route::post('/audits/{audit}/iso50001/4-1/context/docx', [IsoImplementationController::class, 'contextDocxForClient'])->middleware('app.module:audits')->name('audits.iso50001.context.docx');
    Route::post('/audits/{audit}/iso50001/4-1/context/pdf', [IsoImplementationController::class, 'contextPdfForClient'])->middleware('app.module:audits')->name('audits.iso50001.context.pdf');
    Route::post('/audits/{audit}/iso50001/4-1/context/pdf-preview', [IsoImplementationController::class, 'contextPdfPreviewForClient'])->middleware('app.module:audits')->name('audits.iso50001.context.pdf-preview');
    Route::post('/audits/{audit}/iso50001/{section}/{action}', [IsoImplementationController::class, 'storeForClient'])->middleware('app.module:audits')->name('audits.iso50001.responses.store');
    Route::post('/audits/{audit}/iso50001/{section}/{action}/pdf', [IsoImplementationController::class, 'generateForClient'])->middleware('app.module:audits')->name('audits.iso50001.responses.pdf');
    Route::get('/audits/{audit}/iso-documents/templates/{document}', [ClientAuditController::class, 'downloadIsoTemplateDocument'])->middleware('app.module:audits')->name('audits.iso-documents.templates.download');
    Route::get('/audits/{audit}/iso-documents/{document}', [ClientAuditController::class, 'downloadIsoDocument'])->middleware('app.module:audits')->name('audits.iso-documents.download');
    Route::delete('/audits/{audit}/iso-documents/{document}', [ClientAuditController::class, 'destroyIsoDocument'])->middleware('app.module:audits')->name('audits.iso-documents.destroy');
    Route::post('/audits/{audit}/iso-documents/{document}/copy', [IsoDocumentCopyController::class, 'store'])->middleware('app.module:audits')->name('audits.iso-documents.copy');
    Route::get('/audits/{audit}/documents/{document}', [ClientAuditController::class, 'downloadDocument'])->middleware('app.module:audits')->name('audits.documents.download');
    Route::get('/audits/{audit}/gantt/export', [ClientAuditController::class, 'exportGantt'])->middleware('app.module:audits')->name('audits.gantt.export');
    Route::get('/offers', [ClientOfferController::class, 'index'])->middleware('app.module:offers')->name('offers');
    Route::get('/offers/{offer}', [ClientOfferController::class, 'show'])->middleware('app.module:offers')->name('offers.show');
    Route::post('/offers/{offer}/accept', [ClientOfferController::class, 'accept'])->middleware('app.module:offers')->name('offers.accept');
    Route::post('/offers/{offer}/reject', [ClientOfferController::class, 'reject'])->middleware('app.module:offers')->name('offers.reject');
    Route::post('/offers/{offer}/negotiate', [ClientOfferController::class, 'negotiate'])->middleware('app.module:offers')->name('offers.negotiate');
    Route::get('/request-offer', [ClientOfferRequestController::class, 'index'])->middleware('app.module:offers')->name('request-offer');
    Route::post('/request-offer', [ClientOfferRequestController::class, 'store'])->middleware('app.module:offers')->name('request-offer.store');
    Route::get('/request-offer/{offerRequest}', [ClientOfferRequestController::class, 'show'])->middleware('app.module:offers')->name('request-offer.show');
    Route::get('/documents', [ClientDocumentController::class, 'index'])->middleware('app.module:documents')->name('documents');
    Route::get('/chat', [ClientChatController::class, 'index'])->middleware('app.module:client_zone')->name('chat');
    Route::post('/chat/send', [ClientChatController::class, 'send'])->middleware('app.module:client_zone')->name('chat.send');
    Route::get('/chat/poll', [ClientChatController::class, 'poll'])->middleware('app.module:client_zone')->name('chat.poll');
    Route::post('/chat/end', [ClientChatController::class, 'endConversation'])->middleware('app.module:client_zone')->name('chat.end');
    Route::get('/users', [ClientUserController::class, 'index'])->middleware(['client.admin', 'app.module:client_zone'])->name('users');
    Route::post('/users', [ClientUserController::class, 'store'])->middleware(['client.admin', 'app.module:client_zone'])->name('users.store');
    Route::delete('/users/{user}', [ClientUserController::class, 'destroy'])->middleware(['client.admin', 'app.module:client_zone'])->name('users.destroy');
    Route::delete('/users/{user}/permanent', [ClientUserController::class, 'permanentDelete'])->middleware(['client.admin', 'app.module:client_zone'])->name('users.permanent-delete');
});

Route::prefix('client-zone')->name('client-zone.')->middleware(['auth', 'staff.role', 'full.staff', 'app.module:client_zone'])->group(function () {
    Route::get('/cylinders', [CylinderController::class, 'index'])->middleware(['client.zone.session', 'app.module:cylinders'])->name('cylinders.index');
    Route::get('/cylinders/{cylinder}', [CylinderController::class, 'show'])->middleware(['client.zone.session', 'app.module:cylinders'])->name('cylinders.show');
    Route::get('/cylinders/{cylinder}/videos/{video}', [CylinderController::class, 'video'])->middleware(['client.zone.session', 'app.module:cylinders'])->name('cylinders.videos.show');
    Route::get('/cylinders/{cylinder}/photo', [CylinderController::class, 'photo'])->middleware(['client.zone.session', 'app.module:cylinders'])->name('cylinders.photo');
    Route::get('/cylinders/{cylinder}/inspections/{inspection}/media', [CylinderController::class, 'inspectionMedia'])->middleware(['client.zone.session', 'app.module:cylinders'])->name('cylinders.inspections.media');
    Route::get('/cylinders/{cylinder}/inspections/{inspection}/photos/{photo}', [CylinderController::class, 'inspectionPhoto'])->middleware(['client.zone.session', 'app.module:cylinders'])->name('cylinders.inspections.photos.show');
    Route::get('/', [ClientZoneController::class, 'index'])->name('index');
    Route::post('/impersonate/{company}', [ClientZoneController::class, 'impersonate'])->name('impersonate');
    Route::post('/stop', [ClientZoneController::class, 'stopImpersonate'])->name('stop');
    Route::get('/dashboard', [ClientZoneController::class, 'dashboard'])->middleware('client.zone.session')->name('dashboard');
    Route::get('/audits', [ClientZoneController::class, 'audits'])->middleware(['client.zone.session', 'app.module:audits'])->name('audits');
    Route::get('/offers', [ClientZoneController::class, 'offers'])->middleware(['client.zone.session', 'app.module:offers'])->name('offers');
    Route::get('/request-offer', [ClientZoneController::class, 'requestOffer'])->middleware(['client.zone.session', 'app.module:offers'])->name('request-offer');
    Route::get('/documents', [ClientZoneController::class, 'documents'])->middleware(['client.zone.session', 'app.module:documents'])->name('documents');
    Route::get('/chat', [ClientZoneController::class, 'chat'])->middleware(['client.zone.session', 'app.module:client_zone'])->name('chat');
    Route::get('/users', [ClientZoneController::class, 'users'])->middleware(['client.zone.session', 'app.module:client_zone'])->name('users');
});

Route::get('audit-types/versions/{version}/preview', [AuditTypeController::class, 'previewVersion'])->middleware(['auth', 'staff.role', 'app.module:audits'])->name('audit-types.versions.preview');

Route::middleware(['auth', 'staff.role'])->group(function () {
    Route::get('/document-downloads', DocumentArchiveController::class)->middleware('throttle:10,1')->name('documents.download-selected');
    Route::middleware('app.module:crm')->group(function () {
        Route::get('/companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
        Route::post('/companies/{company}/contracts', [CompanyContractController::class, 'store'])->middleware(['app.module:documents', 'app.permission:documents.upload'])->name('companies.contracts.store');
        Route::post('/companies/{company}/contracts/nda', [CompanyContractController::class, 'generate'])->middleware(['app.module:documents', 'app.permission:documents.upload'])->name('companies.contracts.generate');
        Route::post('/companies/{company}/document-links', [DocumentLinkController::class, 'storeCompany'])->middleware('app.permission:crm.companies.manage')->name('companies.document-links.store');
        Route::delete('/companies/{company}/document-links/{link}', [DocumentLinkController::class, 'destroyCompany'])->middleware('app.permission:crm.companies.manage')->name('companies.document-links.destroy');
        Route::put('/companies/{company}', [CompanyController::class, 'update'])->middleware('app.permission:crm.companies.manage')->name('companies.update');
        Route::patch('/companies/{company}/notes', [CompanyController::class, 'updateNotes'])->middleware('app.permission:crm.companies.manage')->name('companies.notes.update');
        Route::post('/companies/{company}/accept', [CompanyController::class, 'accept'])->middleware('app.permission:crm.companies.manage')->name('companies.accept');
        Route::post('/companies/{company}/users', [CompanyController::class, 'storeUser'])->middleware('app.permission:crm.companies.manage')->name('companies.users.store');
        Route::post('/companies/{company}/assign-existing', [CompanyController::class, 'assignExisting'])->middleware('app.permission:crm.companies.manage')->name('companies.users.assignExisting');
        Route::put('/companies/{company}/users/{user}', [CompanyController::class, 'updateUser'])->middleware('app.permission:crm.companies.manage')->name('companies.users.update');
        Route::delete('/companies/{company}/users/{user}', [CompanyController::class, 'destroyUser'])->middleware('app.permission:crm.companies.manage')->name('companies.users.destroy');
        Route::post('/companies', [CompanyController::class, 'store'])->middleware('app.permission:crm.companies.manage')->name('companies.store');
    });
    Route::get('/profile', [ProfileController::class, 'edit'])->withoutMiddleware('staff.role')->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->withoutMiddleware('staff.role')->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->withoutMiddleware('staff.role')->name('profile.destroy');

    Route::get('audit-types', [AuditTypeController::class, 'index'])->middleware('app.module:audits')->name('audit-types.index');
    Route::get('audit-types/{auditType}/iso50001/library', [IsoContextReviewController::class, 'template'])->middleware(['app.module:audits', 'app.permission:audits.view'])->name('audit-types.iso50001.library');
    Route::get('audit-types/{auditType}/iso50001/context', [IsoImplementationController::class, 'contextTemplate'])->middleware(['app.module:audits', 'app.permission:audits.view'])->name('audit-types.iso50001.context');
    Route::get('surveys', [AuditTypeController::class, 'surveys'])->middleware('app.module:audits')->name('audits.surveys');
    Route::get('versioning', [AuditTypeController::class, 'versioning'])->middleware('app.module:audits')->name('audits.versioning');
    Route::prefix('audits')->name('audits.')->middleware(['app.module:audits', 'app.permission:audits.view'])->group(function () {
        Route::get('/', [AuditController::class, 'index'])->name('index');
        Route::post('/{audit}/copy', [AuditController::class, 'copy'])->middleware('app.permission:audits.manage')->name('copy');
        Route::post('/', [AuditController::class, 'store'])->middleware('app.permission:audits.manage')->name('store');
        Route::get('/{audit}', [AuditController::class, 'show'])->name('show');
        Route::delete('/{audit}', [AuditController::class, 'destroy'])->name('destroy');
        Route::put('/{audit}', [AuditController::class, 'update'])->middleware('app.permission:audits.manage')->name('update');
        Route::post('/{audit}/tasks', [AuditController::class, 'storeTask'])->middleware('app.permission:audits.manage,audits.schedule.manage')->name('tasks.store');
        Route::post('/{audit}/tasks/reorder', [AuditController::class, 'reorderTasks'])->middleware('app.permission:audits.manage,audits.schedule.manage')->name('tasks.reorder');
        Route::post('/{audit}/gantt/undo', [AuditController::class, 'undoGantt'])->middleware('app.permission:audits.manage,audits.schedule.manage')->name('gantt.undo');
        Route::delete('/{audit}/tasks/bulk', [AuditController::class, 'bulkDestroyTasks'])->middleware('app.permission:audits.manage,audits.schedule.manage')->name('tasks.bulk-destroy');
        Route::get('/{audit}/gantt/export', [AuditController::class, 'exportGantt'])->name('gantt.export');
        Route::post('/{audit}/gantt/import', [AuditController::class, 'importGantt'])->middleware('app.permission:audits.manage,audits.schedule.manage')->name('gantt.import');
        Route::match(['put', 'patch'], '/{audit}/tasks/{task}', [AuditController::class, 'updateTask'])->middleware('app.permission:audits.manage,audits.schedule.manage')->name('tasks.update');
        Route::delete('/{audit}/tasks/{task}', [AuditController::class, 'destroyTask'])->middleware('app.permission:audits.manage,audits.schedule.manage')->name('tasks.destroy');
        Route::post('/{audit}/finances/import', [AuditFinanceController::class, 'importFinancialEntries'])->middleware('app.permission:audits.manage')->name('finances.import');
        Route::post('/{audit}/finances/bulk', [AuditFinanceController::class, 'bulkUpdateFinancialEntries'])->middleware('app.permission:audits.manage')->name('finances.bulk');
        Route::patch('/{audit}/finances/{entry}/status', [AuditFinanceController::class, 'updateFinancialEntryStatus'])->middleware('app.permission:audits.manage')->name('finances.status');
        Route::post('/{audit}/finance-groups', [AuditFinanceController::class, 'storeFinanceGroup'])->middleware('app.permission:audits.manage')->name('finance-groups.store');
        Route::delete('/{audit}/finance-groups/{group}', [AuditFinanceController::class, 'destroyFinanceGroup'])->middleware('app.permission:audits.manage')->name('finance-groups.destroy');
        Route::post('/{audit}/document-folders', [AuditDocumentController::class, 'storeFolder'])->middleware('app.permission:audits.manage')->name('document-folders.store');
        Route::delete('/{audit}/document-folders/{folder}', [AuditDocumentController::class, 'destroyFolder'])->middleware('app.permission:audits.manage')->name('document-folders.destroy');
        Route::patch('/{audit}/documents/{document}/folder', [AuditDocumentController::class, 'move'])->middleware('app.permission:audits.manage')->name('documents.move');
        Route::post('/{audit}/document-links', [DocumentLinkController::class, 'storeAudit'])->middleware('app.permission:audits.manage')->name('document-links.store');
        Route::delete('/{audit}/document-links/{link}', [DocumentLinkController::class, 'destroyAudit'])->middleware('app.permission:audits.manage')->name('document-links.destroy');
        Route::post('/{audit}/public-gantt', [AuditGanttShareController::class, 'store'])->middleware('app.permission:audits.manage,audits.schedule.manage')->name('public-gantt.generate');
        Route::delete('/{audit}/public-gantt', [AuditGanttShareController::class, 'destroy'])->middleware('app.permission:audits.manage,audits.schedule.manage')->name('public-gantt.destroy');
        Route::post('/{audit}/finances', [AuditFinanceController::class, 'storeFinancialEntry'])->middleware('app.permission:audits.manage')->name('finances.store');
        Route::match(['put', 'patch'], '/{audit}/finances/{entry}', [AuditFinanceController::class, 'updateFinancialEntry'])->middleware('app.permission:audits.manage')->name('finances.update');
        Route::delete('/{audit}/finances/{entry}', [AuditFinanceController::class, 'destroyFinancialEntry'])->middleware('app.permission:audits.manage')->name('finances.destroy');
        Route::post('/{audit}/surveys', [AuditController::class, 'storeSurvey'])->middleware('app.permission:audits.manage')->name('surveys.store');
        Route::put('/{audit}/surveys/{survey}', [AuditController::class, 'updateSurvey'])->middleware('app.permission:audits.manage')->name('surveys.update');
        Route::delete('/{audit}/surveys/{survey}', [AuditController::class, 'destroySurvey'])->middleware('app.permission:audits.manage')->name('surveys.destroy');
        Route::post('/{audit}/passports', [AuditController::class, 'storePassport'])->middleware('app.permission:audits.manage')->name('passports.store');
        Route::post('/{audit}/documents', [AuditDocumentController::class, 'storeDocument'])->middleware('app.permission:audits.manage')->name('documents.store');
        Route::post('/{audit}/iso-documents', [AuditController::class, 'storeIsoDocument'])->middleware('app.permission:audits.manage')->name('iso-documents.store');
        Route::post('/{audit}/iso50001/4-1/context', [IsoImplementationController::class, 'storeContext'])->middleware('app.permission:audits.manage')->name('iso50001.context.store');
        Route::get('/{audit}/iso50001/4-1/context', [IsoImplementationController::class, 'contextScreen'])->middleware('app.permission:audits.manage')->name('iso50001.context.show');
        Route::post('/{audit}/iso50001/4-1/context/docx', [IsoImplementationController::class, 'contextDocx'])->middleware('app.permission:audits.manage')->name('iso50001.context.docx');
        Route::post('/{audit}/iso50001/4-1/context/pdf', [IsoImplementationController::class, 'contextPdf'])->middleware('app.permission:audits.manage')->name('iso50001.context.pdf');
        Route::post('/{audit}/iso50001/4-1/context/pdf-preview', [IsoImplementationController::class, 'contextPdfPreview'])->middleware('app.permission:audits.manage')->name('iso50001.context.pdf-preview');
        Route::post('/{audit}/iso50001/{section}/{action}', [IsoImplementationController::class, 'store'])->middleware('app.permission:audits.manage')->name('iso50001.responses.store');
        Route::post('/{audit}/iso50001/{section}/{action}/pdf', [IsoImplementationController::class, 'generate'])->middleware('app.permission:audits.manage')->name('iso50001.responses.pdf');
        Route::get('/{audit}/iso-documents/{document}', [AuditController::class, 'downloadIsoDocument'])->name('iso-documents.download');
        Route::delete('/{audit}/iso-documents/{document}', [AuditController::class, 'destroyIsoDocument'])->middleware('app.permission:audits.manage')->name('iso-documents.destroy');
        Route::post('/{audit}/iso-documents/{document}/copy', [IsoDocumentCopyController::class, 'store'])->middleware('app.permission:audits.manage')->name('iso-documents.copy');
        Route::get('/{audit}/documents/{document}', [AuditController::class, 'downloadDocument'])->name('documents.download');
        Route::delete('/{audit}/documents/{document}', [AuditDocumentController::class, 'destroyDocument'])->middleware('app.permission:audits.manage')->name('documents.destroy');
    });
    Route::prefix('energy-passports')->name('energy-passports.')->middleware(['app.module:audits', 'app.permission:audits.passports.view'])->group(function () {
        Route::get('/', [EnergyPassportController::class, 'index'])->name('index');
        Route::get('/templates/{template}', [EnergyPassportController::class, 'showTemplate'])->name('templates.show');
        Route::get('/{energyPassport}/edit', [EnergyPassportController::class, 'edit'])->name('edit');
        Route::post('/', [EnergyPassportController::class, 'store'])->middleware('app.permission:audits.passports.manage')->name('store');
        Route::put('/{energyPassport}', [EnergyPassportController::class, 'update'])->middleware('app.permission:audits.passports.manage')->name('update');
        Route::delete('/{energyPassport}', [EnergyPassportController::class, 'destroy'])->middleware('app.permission:audits.passports.manage')->name('destroy');
        Route::post('/templates/import', [EnergyPassportController::class, 'importTemplate'])->middleware('app.permission:audits.passports.manage')->name('templates.import');
    });
    Route::get('audit-types/{auditType}/questionnaires/{section}', [IsoQuestionnairePreviewController::class, 'show'])->middleware(['app.module:audits', 'app.permission:audits.view'])->name('audit-types.questionnaire-preview');
    Route::get('audit-types/{auditType}', [AuditTypeController::class, 'show'])->middleware('app.module:audits')->name('audit-types.show');
    Route::post('audit-types/{auditType}/presentations', [IsoPresentationController::class, 'store'])->middleware(['app.module:audits', 'app.permission:audits.types.manage', 'throttle:3,1'])->name('audit-types.presentations.store');
    Route::put('audit-types/{auditType}/presentations/{presentation}', [IsoPresentationController::class, 'update'])->middleware(['app.module:audits', 'app.permission:audits.types.manage', 'throttle:3,1'])->name('audit-types.presentations.update');
    Route::delete('audit-types/{auditType}/presentations/{presentation}', [IsoPresentationController::class, 'destroy'])->middleware(['app.module:audits', 'app.permission:audits.types.manage'])->name('audit-types.presentations.destroy');
    Route::get('audit-types/{auditType}/presentations/{presentation}/slides/{slide}', [IsoPresentationController::class, 'templateSlide'])->whereNumber('slide')->middleware(['app.module:audits', 'app.permission:audits.view'])->name('audit-types.presentations.slide');
    Route::get('audits/{audit}/presentations/{presentation}/slides/{slide}', [IsoPresentationController::class, 'auditSlide'])->whereNumber('slide')->middleware(['app.module:audits', 'app.permission:audits.view'])->name('audits.presentations.slide');
    Route::post('audit-types/{auditType}/iso-documents', [AuditTypeController::class, 'storeIsoDocument'])->middleware(['app.module:audits', 'app.permission:audits.types.manage'])->name('audit-types.iso-documents.store');
    Route::get('audit-types/{auditType}/iso-documents/{document}', [AuditTypeController::class, 'downloadIsoDocument'])->middleware('app.module:audits')->name('audit-types.iso-documents.download');
    Route::delete('audit-types/{auditType}/iso-documents/{document}', [AuditTypeController::class, 'destroyIsoDocument'])->middleware(['app.module:audits', 'app.permission:audits.types.manage'])->name('audit-types.iso-documents.destroy');
    Route::post('audit-types/{auditType}/training-videos', [AuditTypeController::class, 'storeTrainingVideo'])->middleware(['app.module:audits', 'app.permission:audits.types.manage'])->name('audit-types.training-videos.store');
    Route::put('audit-types/{auditType}/training-videos/{video}', [AuditTypeController::class, 'updateTrainingVideo'])->middleware(['app.module:audits', 'app.permission:audits.types.manage'])->name('audit-types.training-videos.update');
    Route::delete('audit-types/{auditType}/training-videos/{video}', [AuditTypeController::class, 'destroyTrainingVideo'])->middleware(['app.module:audits', 'app.permission:audits.types.manage'])->name('audit-types.training-videos.destroy');
    Route::post('audit-types/{auditType}/versions', [AuditTypeController::class, 'storeVersion'])->middleware(['app.module:audits', 'app.permission:audits.types.manage'])->name('audit-types.versions.store');
    Route::post('audit-types/versions/{version}/set-current', [AuditTypeController::class, 'setAsCurrent'])->middleware(['app.module:audits', 'app.permission:audits.types.manage'])->name('audit-types.versions.set-current');

    Route::prefix('offer-requests')->name('offer-requests.')->middleware('app.module:offers')->group(function () {
        Route::get('/create', [OfferRequestController::class, 'create'])->name('create');
        Route::post('/', [OfferRequestController::class, 'store'])->name('store');
        Route::get('/{offerRequest}', [OfferRequestController::class, 'show'])->name('show');
        Route::get('/{offerRequest}/edit', [OfferRequestController::class, 'edit'])->name('edit');
        Route::put('/{offerRequest}', [OfferRequestController::class, 'update'])->name('update');
        Route::patch('/{offerRequest}/status', [OfferRequestController::class, 'updateStatus'])->name('update-status');
        Route::delete('/{offerRequest}', [OfferRequestController::class, 'destroy'])->name('destroy');
        Route::post('/{offerRequest}/public-link', [OfferRequestController::class, 'savePublic'])->name('save-public');
        Route::get('/{offerRequest}/pdf', [OfferRequestController::class, 'pdf'])->name('pdf');
    });

    Route::prefix('offer-forms')->name('offer-forms.')->middleware('app.module:offers')->group(function () {
        Route::get('/', [OfferFormTemplateController::class, 'index'])->name('index');
        Route::post('/', [OfferFormTemplateController::class, 'store'])->name('store');
        Route::put('/{offerForm}', [OfferFormTemplateController::class, 'update'])->name('update');
        Route::delete('/{offerForm}', [OfferFormTemplateController::class, 'destroy'])->name('destroy');
        Route::patch('/{offerForm}/toggle', [OfferFormTemplateController::class, 'toggleActive'])->name('toggle');
    });

    Route::prefix('pricing-catalog')->name('pricing-catalog.')->middleware(['staff.role', 'app.module:offers'])->group(function () {
        Route::get('/', [PriceCatalogController::class, 'index'])->name('index');
        Route::post('/', [PriceCatalogController::class, 'store'])->name('store');
        Route::put('/{priceCatalogItem}', [PriceCatalogController::class, 'update'])->name('update');
        Route::patch('/{priceCatalogItem}/toggle', [PriceCatalogController::class, 'toggle'])->name('toggle');
    });

    Route::prefix('chat')->name('chat.')->middleware('app.module:client_zone')->group(function () {
        Route::get('/', [ChatController::class, 'index'])->name('index');
        Route::get('/{company}', [ChatController::class, 'show'])->name('show');
        Route::post('/{company}/send', [ChatController::class, 'send'])->name('send');
        Route::get('/{company}/poll', [ChatController::class, 'poll'])->name('poll');
        Route::post('/{company}/end', [ChatController::class, 'endConversation'])->name('end');
        Route::get('/{company}/archive/{conversationId}', [ChatController::class, 'archiveConversation'])->name('archive');
    });

    Route::prefix('offers')->name('offers.')->middleware('app.module:offers')->group(function () {
        Route::get('/template/{offer}', [OfferController::class, 'getTemplate'])->name('template');
        Route::post('/ai-assist', [OfferController::class, 'aiAssist'])->name('ai-assist');
        Route::get('/', [OfferController::class, 'index'])->name('index');
        Route::get('/create', [OfferController::class, 'create'])->middleware('app.permission:offers.create')->name('create');
        Route::get('/get-distance', [OfferController::class, 'getDistance'])->name('get-distance');
        Route::post('/', [OfferController::class, 'store'])->middleware('app.permission:offers.create')->name('store');
        Route::get('/{offer}', [OfferController::class, 'show'])->name('show');
        Route::get('/{offer}/edit', [OfferController::class, 'edit'])->name('edit');
        Route::get('/{offer}/pdf', [OfferController::class, 'pdf'])->name('pdf');
        Route::get('/{offer}/word', [OfferController::class, 'downloadWord'])->name('download-word');
        Route::post('/{offer}/save-to-storage', [OfferController::class, 'saveToStorage'])->name('save-to-storage');
        Route::put('/{offer}', [OfferController::class, 'update'])->name('update');
        Route::delete('/{offer}', [OfferController::class, 'destroy'])->name('destroy');
        Route::patch('/{offer}/status', [OfferController::class, 'updateStatus'])->name('status');
        Route::post('/{offer}/messages', [OfferController::class, 'storeMessage'])->name('messages.store');
        Route::post('/{offer}/save-as-template', [OfferController::class, 'saveAsTemplate'])->name('save-as-template');
        Route::post('/{offer}/clone', [OfferController::class, 'clone'])->middleware('app.permission:offers.create')->name('clone');
        Route::patch('/{offer}/unit-prices', [OfferController::class, 'updateUnitPrices'])->name('unit-prices');
    });

    Route::prefix('settings')->name('settings.')->middleware('full.staff')->group(function () {
        Route::get('/', fn () => redirect()->route('settings.users.index'))->name('index');
        Route::get('archive', [Settings\ArchiveController::class, 'index'])->middleware('app.permission:settings.archive.view')->name('archive.index');
        Route::delete('archive/companies/{company}', [Settings\ArchiveController::class, 'destroyCompany'])->middleware('app.permission:settings.archive.view')->name('archive.companies.destroy');
        Route::get('roles', [Settings\RoleController::class, 'index'])->middleware('app.permission:settings.roles.manage')->name('roles.index');
        Route::post('roles', [Settings\RoleController::class, 'store'])->middleware('app.permission:settings.roles.manage')->name('roles.store');
        Route::put('roles/{role}', [Settings\RoleController::class, 'update'])->middleware('app.permission:settings.roles.manage')->name('roles.update');
        Route::delete('roles/{role}', [Settings\RoleController::class, 'destroy'])->middleware('app.permission:settings.roles.manage')->name('roles.destroy');
        Route::get('users/permission-access', [Settings\UserController::class, 'permissionAccess'])->middleware('app.permission:settings.users.manage')->name('users.permission-access');
        Route::delete('users/{user}/permission-access', [Settings\UserController::class, 'revokePermission'])->middleware('app.permission:settings.users.manage')->name('users.permission-access.revoke');
        Route::resource('users', Settings\UserController::class)->names('users')->except('destroy')->middlewareFor(['index', 'show'], 'app.permission:settings.users.view')->middlewareFor(['store', 'update'], 'app.permission:settings.users.manage');
        Route::delete('users/{user}', [Settings\UserController::class, 'destroy'])
            ->middleware(['auth', 'app.permission:settings.users.manage'])
            ->name('users.destroy')
            ->withTrashed();
        Route::post('users/{user}/unlock', [Settings\AccountSecurityController::class, 'unlock'])->name('users.unlock');
        Route::post('users/{user}/restore', [Settings\UserController::class, 'restore'])
            ->middleware('app.permission:settings.users.manage')
            ->name('users.restore')
            ->withTrashed();
        Route::delete('users/{user}/force-destroy', [Settings\UserController::class, 'forceDestroy'])
            ->middleware(['auth', 'app.permission:settings.users.manage'])
            ->name('users.forceDestroy')
            ->withTrashed();
        Route::post('users/{user}/assign-company', [Settings\UserController::class, 'assignCompany'])
            ->middleware(['auth', 'app.permission:settings.users.manage'])
            ->name('users.assignCompany');
        Route::post('users/{user}/assign-to-company', [Settings\UserController::class, 'assignToCompany'])
            ->middleware(['auth', 'app.permission:settings.users.manage'])
            ->name('users.assign-to-company')
            ->withTrashed();
        Route::get('users/{user}/auditor-access', [Settings\UserController::class, 'showAuditorAccess'])
            ->name('users.auditor-access');
        Route::post('users/{user}/auditor-access', [Settings\UserController::class, 'storeAuditorAccess'])
            ->name('users.auditor-access.store');
        Route::patch('users/{user}/auditor-access/{access}', [Settings\UserController::class, 'updateAuditorAccess'])
            ->name('users.auditor-access.update');
        Route::delete('users/{user}/auditor-access/{access}', [Settings\UserController::class, 'destroyAuditorAccess'])
            ->name('users.auditor-access.destroy');
        Route::post('users/{user}/auditor-documents', [Settings\UserController::class, 'assignAuditorDocument'])
            ->name('users.auditor-documents');
        Route::middleware('app.permission:settings.company.manage')->group(function () {
            Route::get('company', [Settings\CompanySettingsController::class, 'index'])->name('company');
            Route::post('company/fetch-gus', [CompanyController::class, 'fetchGus'])->name('company.fetchGus');
            Route::get('company/offer-preview', [OfferController::class, 'previewDesign'])->name('company.offer-preview');
            Route::post('company/test-mail', Settings\TestMailController::class)->middleware('throttle:1,1')->name('company.test-mail');
            Route::post('company', [Settings\CompanySettingsController::class, 'update'])->name('company.update');
            Route::post('company/sync-owner', [Settings\CompanySettingsController::class, 'syncOwner'])->name('company.sync-owner');
        });
    });

    Route::prefix('documents')->name('documents.')->middleware('app.module:documents')->group(function () {
        Route::get('/', [DocumentController::class, 'index'])->name('index');
        Route::post('/', [DocumentController::class, 'store'])->middleware('app.permission:documents.upload')->name('store');
        Route::get('/{document}/download', [DocumentController::class, 'download'])->name('download');
        Route::delete('/{document}', [DocumentController::class, 'destroy'])->middleware('app.permission:documents.delete')->name('destroy');
    });
});

Route::prefix('crm')->name('crm.')->middleware(['auth', 'staff.role', 'app.module:crm'])->group(function () {
    Route::get('/', [CrmController::class, 'index'])->name('index');
    Route::patch('/companies/{company}/dashboard', [CrmController::class, 'toggleDashboard'])->middleware('app.permission:crm.companies.manage')->name('companies.dashboard');
    Route::patch('/companies/{company}/archive', [CrmController::class, 'archiveCompany'])->middleware('app.permission:crm.companies.manage')->name('companies.archive');
    Route::patch('/companies/{company}/restore', [CrmController::class, 'restoreCompany'])->middleware('app.permission:crm.companies.manage')->name('companies.restore');
    Route::delete('/companies/{company}', [CrmController::class, 'destroyCompany'])->middleware('app.permission:crm.companies.manage')->name('companies.destroy');
    Route::post('/opportunities', [CrmController::class, 'storeOpportunity'])->middleware('app.permission:crm.leads.manage')->name('opportunities.store');
    Route::patch('/opportunities/{opportunity}/stage', [CrmController::class, 'updateOpportunityStage'])->name('opportunities.stage');
    Route::patch('/opportunities/{opportunity}', [CrmController::class, 'updateOpportunity'])->name('opportunities.update');
    Route::post('/opportunities/{opportunity}/activities', [CrmController::class, 'storeOpportunityActivity'])->middleware('app.permission:crm.leads.manage')->name('opportunities.activities.store');
    Route::post('/opportunities/{opportunity}/duplicate', [CrmController::class, 'duplicateOpportunity'])->name('opportunities.duplicate');
    Route::post('/opportunities/{opportunity}/attach-offer', [CrmController::class, 'attachOffer'])->name('opportunities.attach-offer');
    Route::delete('/opportunities/{opportunity}', [CrmController::class, 'destroyOpportunity'])->name('opportunities.destroy');
    Route::post('/tasks', [CrmController::class, 'storeTask'])->name('tasks.store');
    Route::post('/tasks/bulk-actions', CrmTaskBulkController::class)->name('tasks.bulk-actions');
    Route::put('/tasks/{task}', [CrmController::class, 'updateTask'])->name('tasks.update');
    Route::delete('/tasks/{task}', [CrmController::class, 'destroyTask'])->name('tasks.destroy');
    Route::patch('/tasks/{taskId}/restore', [CrmController::class, 'restoreTask'])->name('tasks.restore');
    Route::patch('/tasks/{task}/status', [CrmController::class, 'updateTaskStatus'])->name('tasks.status');
    Route::delete('/orphaned-users/{assignmentId}', [CrmController::class, 'detachOrphanedUser'])->name('detach-orphaned-user');
    Route::post('/important-contacts', [ImportantContactController::class, 'store'])->middleware('app.permission:crm.companies.manage')->name('important-contacts.store');
    Route::put('/important-contacts/{importantContact}', [ImportantContactController::class, 'update'])->middleware('app.permission:crm.companies.manage')->name('important-contacts.update');
    Route::delete('/important-contacts/{importantContact}', [ImportantContactController::class, 'destroy'])->middleware('app.permission:crm.companies.manage')->name('important-contacts.destroy');
});

Route::get('/public/project-gantt/{token}', [ProjectScheduleController::class, 'publicGantt'])->name('projects.public-gantt');
Route::get('/shared/project-folder/{share}', [PublicProjectDocumentFolderController::class, 'show'])
    ->middleware(['signed', 'throttle:60,1'])->name('public.project-documents.show');
Route::post('/shared/project-folder/{share}/upload', [PublicProjectDocumentFolderController::class, 'upload'])
    ->middleware(['signed', 'throttle:10,1'])->name('public.project-documents.upload');
Route::get('/shared/project-folder/{share}/documents/{document}', [PublicProjectDocumentFolderController::class, 'download'])
    ->middleware(['signed', 'throttle:60,1'])->name('public.project-documents.download');

Route::get('/public/audit-gantt/{token}', [AuditGanttShareController::class, 'show'])->middleware(['app.module:audits', 'throttle:60,1'])->name('audits.public-gantt');
Route::prefix('projects')->name('projects.')->middleware(['auth', 'staff.role', 'app.module:projects'])->group(function () {
    Route::get('/{project}/work-orders/create', [ProjectWorkOrderController::class, 'create'])->name('work-orders.create');
    Route::post('/{project}/work-orders', [ProjectWorkOrderController::class, 'store'])->name('work-orders.store');
    Route::get('/{project}/work-orders/{workOrder}', [ProjectWorkOrderController::class, 'show'])->name('work-orders.show');
    Route::get('/{project}/work-orders/{workOrder}/edit', [ProjectWorkOrderController::class, 'edit'])->name('work-orders.edit');
    Route::put('/{project}/work-orders/{workOrder}', [ProjectWorkOrderController::class, 'update'])->name('work-orders.update');
    Route::patch('/{project}/work-orders/{workOrder}/status', [ProjectWorkOrderController::class, 'transition'])->name('work-orders.transition');
    Route::delete('/{project}/work-orders/{workOrder}', [ProjectWorkOrderController::class, 'destroy'])->name('work-orders.destroy');
    Route::get('/{project}/work-orders/{workOrder}/document', [ProjectWorkOrderController::class, 'document'])->name('work-orders.document');
    Route::get('/{project}/protocols/create', [ProjectProtocolController::class, 'create'])->name('protocols.create');
    Route::post('/{project}/protocols', [ProjectProtocolController::class, 'store'])->name('protocols.store');
    Route::get('/{project}/protocols/{protocol}/edit', [ProjectProtocolController::class, 'edit'])->name('protocols.edit');
    Route::get('/{project}/protocols/{protocol}/copy', [ProjectProtocolController::class, 'copy'])->name('protocols.copy');
    Route::put('/{project}/protocols/{protocol}', [ProjectProtocolController::class, 'update'])->name('protocols.update');
    Route::delete('/{project}/protocols/{protocol}', [ProjectProtocolController::class, 'destroy'])->name('protocols.destroy');
    Route::get('/{project}/protocols/{protocol}/pdf', [ProjectProtocolController::class, 'pdf'])->name('protocols.pdf');
    Route::get('/', [ProjectController::class, 'index'])->name('index');
    Route::post('/', [ProjectController::class, 'store'])->middleware('app.permission:projects.create')->name('store');
    Route::get('/{project}', [ProjectController::class, 'show'])->name('show');
    Route::post('/{project}/copy', [ProjectController::class, 'copy'])->middleware('app.permission:projects.create')->name('copy');
    Route::put('/{project}', [ProjectController::class, 'update'])->middleware('app.permission:projects.edit')->name('update');
    Route::delete('/{project}', [ProjectController::class, 'destroy'])->name('destroy');
    Route::post('/{project}/tasks', [ProjectScheduleController::class, 'storeTask'])->middleware('app.permission:projects.schedule.manage')->name('tasks.store');
    Route::post('/{project}/tasks/reorder', [ProjectScheduleController::class, 'reorderTasks'])->middleware('app.permission:projects.schedule.manage')->name('tasks.reorder');
    Route::post('/{project}/gantt/undo', [ProjectScheduleController::class, 'undoGantt'])->middleware('app.permission:projects.schedule.manage')->name('gantt.undo');
    Route::delete('/{project}/tasks/bulk', [ProjectScheduleController::class, 'bulkDestroyTasks'])->middleware('app.permission:projects.schedule.manage')->name('tasks.bulk-destroy');
    Route::get('/{project}/gantt/export', [ProjectScheduleController::class, 'exportGantt'])->middleware('app.permission:projects.schedule.view')->name('gantt.export');
    Route::post('/{project}/gantt/import', [ProjectScheduleController::class, 'importGantt'])->middleware('app.permission:projects.schedule.manage')->name('gantt.import');
    Route::patch('/{project}/tasks/{task}', [ProjectScheduleController::class, 'updateTask'])->middleware('app.permission:projects.schedule.manage')->name('tasks.update');
    Route::delete('/{project}/tasks/{task}', [ProjectScheduleController::class, 'destroyTask'])->middleware('app.permission:projects.schedule.manage')->name('tasks.destroy');
    Route::post('/{project}/public-gantt', [ProjectScheduleController::class, 'generatePublicGantt'])->middleware('app.permission:projects.schedule.manage')->name('public-gantt.generate');
    Route::post('/{project}/document-links', [DocumentLinkController::class, 'storeProject'])->middleware('app.permission:projects.documents.manage')->name('document-links.store');
    Route::delete('/{project}/document-links/{link}', [DocumentLinkController::class, 'destroyProject'])->middleware('app.permission:projects.documents.manage')->name('document-links.destroy');
    Route::post('/{project}/finances', [ProjectFinanceController::class, 'storeFinancialEntry'])->middleware('app.permission:projects.finances.manage')->name('finances.store');
    Route::post('/{project}/finances/import', [ProjectFinanceController::class, 'importFinancialEntries'])->middleware('app.permission:projects.finances.manage')->name('finances.import');
    Route::post('/{project}/finances/bulk', [ProjectFinanceController::class, 'bulkUpdateFinancialEntries'])->middleware('app.permission:projects.finances.manage')->name('finances.bulk');
    Route::patch('/{project}/finances/{entry}/status', [ProjectFinanceController::class, 'updateFinancialEntryStatus'])->middleware('app.permission:projects.finances.manage')->name('finances.status');
    Route::patch('/{project}/finances/{entry}', [ProjectFinanceController::class, 'updateFinancialEntry'])->middleware('app.permission:projects.finances.manage')->name('finances.update');
    Route::delete('/{project}/finances/{entry}', [ProjectFinanceController::class, 'destroyFinancialEntry'])->middleware('app.permission:projects.finances.manage')->name('finances.destroy');
    Route::post('/{project}/finance-groups', [ProjectFinanceController::class, 'storeFinanceGroup'])->middleware('app.permission:projects.finances.manage')->name('finance-groups.store');
    Route::delete('/{project}/finance-groups/{group}', [ProjectFinanceController::class, 'destroyFinanceGroup'])->middleware('app.permission:projects.finances.manage')->name('finance-groups.destroy');
    Route::post('/{project}/requirements/{requirement}/warehouse', [ProjectRequirementController::class, 'addToWarehouse'])->middleware(['app.permission:projects.requirements.manage', 'app.module:warehouse', 'app.permission:warehouse.manage'])->name('requirements.warehouse');
    Route::get('/{project}/requirements/warehouse-catalog', [ProjectRequirementController::class, 'warehouseCatalog'])->middleware(['app.permission:projects.requirements.manage', 'app.module:warehouse'])->name('requirements.warehouse-catalog');
    Route::post('/{project}/requirements', [ProjectRequirementController::class, 'storeRequirement'])->middleware('app.permission:projects.requirements.manage')->name('requirements.store');
    Route::get('/{project}/requirements/from-offer', [ProjectOfferRequirementController::class, 'create'])->middleware('app.permission:projects.requirements.manage')->name('requirements.from-offer');
    Route::post('/{project}/requirements/from-offer', [ProjectOfferRequirementController::class, 'store'])->middleware('app.permission:projects.requirements.manage')->name('requirements.from-offer.store');
    Route::get('/{project}/requirements/template', [ProjectRequirementController::class, 'downloadRequirementsTemplate'])->middleware('app.permission:projects.requirements.view')->name('requirements.template');
    Route::get('/{project}/requirements/export', [ProjectRequirementController::class, 'exportRequirements'])->middleware('app.permission:projects.requirements.view')->name('requirements.export');
    Route::post('/{project}/requirements/import', [ProjectRequirementController::class, 'importRequirements'])->middleware('app.permission:projects.requirements.manage')->name('requirements.import');
    Route::post('/{project}/requirements/bulk', [ProjectRequirementController::class, 'bulkUpdateRequirements'])->middleware('app.permission:projects.requirements.manage')->name('requirements.bulk');
    Route::patch('/{project}/requirements/{requirement}/status', [ProjectRequirementController::class, 'updateRequirementStatus'])->middleware('app.permission:projects.requirements.manage')->name('requirements.status');
    Route::patch('/{project}/requirements/{requirement}', [ProjectRequirementController::class, 'updateRequirement'])->middleware('app.permission:projects.requirements.manage')->name('requirements.update');
    Route::delete('/{project}/requirements/{requirement}', [ProjectRequirementController::class, 'destroyRequirement'])->middleware('app.permission:projects.requirements.manage')->name('requirements.destroy');
    Route::post('/{project}/documents', [ProjectDocumentController::class, 'storeDocument'])->middleware('app.permission:projects.documents.manage')->name('documents.store');
    Route::patch('/{project}/documents/{document}/folder', [ProjectDocumentController::class, 'move'])->middleware('app.permission:projects.documents.manage')->name('documents.move');
    Route::get('/{project}/documents/{document}', [ProjectDocumentController::class, 'downloadDocument'])->name('documents.download');
    Route::delete('/{project}/documents/{document}', [ProjectDocumentController::class, 'destroyDocument'])->middleware('app.permission:projects.documents.manage')->name('documents.destroy');
    Route::post('/{project}/document-folders', [ProjectDocumentFolderController::class, 'store'])->middleware('app.permission:projects.documents.manage')->name('document-folders.store');
    Route::delete('/{project}/document-folders/{folder}', [ProjectDocumentFolderController::class, 'destroy'])->middleware('app.permission:projects.documents.manage')->name('document-folders.destroy');
    Route::post('/{project}/document-folders/{folder}/shares', [ProjectDocumentFolderController::class, 'share'])->middleware('app.permission:projects.documents.manage')->name('document-folders.shares.store');
    Route::patch('/{project}/document-folders/{folder}/shares/{share}', [ProjectDocumentFolderController::class, 'updateAccess'])->middleware('app.permission:projects.documents.manage')->name('document-folders.shares.update');
    Route::patch('/{project}/document-folders/{folder}/shares/{share}/revoke', [ProjectDocumentFolderController::class, 'revoke'])->middleware('app.permission:projects.documents.manage')->name('document-folders.shares.revoke');
});

Route::prefix('suppliers')->name('suppliers.')->middleware(['auth', 'staff.role', 'app.module:crm'])->group(function () {
    Route::post('/', [SupplierController::class, 'store'])->name('store');
    Route::get('/', [SupplierController::class, 'index'])->name('index');
    Route::get('/{supplier}', [SupplierController::class, 'show'])->name('show');
    Route::put('/{supplier}', [SupplierController::class, 'update'])->name('update');
    Route::delete('/{supplier}', [SupplierController::class, 'destroy'])->name('destroy');
});

// Session check endpoint (used by session-expired modal JS)
Route::get('/session-check', function () {
    return response()->json(['authenticated' => auth()->check()]);
})->name('session.check');

require __DIR__.'/auth.php';

Route::put('/workspace-document-sharing/{kind}/{workspace}/{resource}/{id}', [DocumentUserSharingController::class, 'update'])
    ->middleware(['auth', 'staff.role', 'throttle:30,1'])->whereIn('kind', ['project', 'audit'])->whereIn('resource', ['folder', 'document'])
    ->whereNumber('workspace')->whereNumber('id')->name('workspace-document-sharing.update');

Route::middleware(['auth', 'staff.role'])->prefix('internal-chat')->name('internal-chat.')->group(function () {
    Route::get('/users', [InternalChatController::class, 'users'])->name('users');
    Route::get('/', [InternalChatController::class, 'index'])->name('index');
    Route::post('/', [InternalChatController::class, 'start'])->middleware('throttle:30,1')->name('start');
    Route::get('/{id}', [InternalChatController::class, 'show'])->whereNumber('id')->name('show');
    Route::post('/{id}/messages', [InternalChatController::class, 'send'])->whereNumber('id')->middleware('throttle:30,1')->name('send');
    Route::post('/{id}/read', [InternalChatController::class, 'read'])->whereNumber('id')->middleware('throttle:120,1')->name('read');
});

Route::get('/my-board', [BoardController::class, 'index'])->middleware('auth')->name('board.mine');
Route::middleware(['auth', 'staff.role'])->group(function () {
    Route::get('/my-board/open/{kind}/{id}', [BoardController::class, 'open'])->whereIn('kind', ['task', 'board', 'meeting'])->whereNumber('id')->name('board.open');
    Route::delete('/my-board/{kind}/{id}', [TaskDeletionController::class, 'destroy'])->name('board.permanent-delete');
    Route::patch('/my-board/{kind}/{id}/archive', [TaskArchiveController::class, 'update'])->name('board.archive');
    Route::put('/my-board/{kind}/{id}/participants', [BoardCollaborationController::class, 'participants'])->name('board.participants');
    Route::patch('/my-board/crm/{task}/status', [BoardCollaborationController::class, 'crmStatus'])->name('board.crm.status');
    Route::post('/boards/{type}/{id}', [BoardController::class, 'store'])->name('board.store');
    Route::put('/board-tasks/{card}', [BoardController::class, 'update'])->name('board.update');
    Route::patch('/board-tasks/{card}/status', [BoardController::class, 'status'])->name('board.status');
    Route::delete('/board-tasks/{card}', [BoardController::class, 'destroy'])->name('board.destroy');
});
