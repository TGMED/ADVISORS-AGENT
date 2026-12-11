<?php

use App\Http\Controllers\AdminAgentController;
use App\Http\Controllers\AdminApplicationController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminDocumentChecklistController;
use App\Http\Controllers\AdminStudentController;
use App\Http\Controllers\ApplicationDocumentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\BdmOfficerController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\SchoolController;
use App\Http\Middleware\CheckUserIsAgent;
use App\Http\Middleware\CheckUserIsCounselor;
use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'auth'], function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login']);
    Route::post('otp', [AuthController::class, 'sendOtp']);
    Route::post('reset-password', [AuthController::class, 'restPassword']);
    Route::post('verify-otp', [AuthController::class, 'verifyOtp']);
});

// Course routes
Route::get('courses', [CourseController::class, 'index']);
Route::get('courses/{id}', [CourseController::class, 'show']);

// School routes
Route::get('schools', [SchoolController::class, 'index']);
Route::get('schools/{id}', [SchoolController::class, 'show']);

// Country routes
Route::get('countries', [CountryController::class, 'index']);
Route::get('countries/{id}', [CountryController::class, 'show']);

// Application status route
Route::get('application-status', [ApplicationController::class, 'getApplicationStatus']);
Route::get('document-requirements', [ApplicationDocumentController::class, 'requirements']);

// Application documents: reading is open to agents (their own applications) and counselors (all)
Route::group(['middleware' => ['auth:api']], function () {
    Route::get('applications/{application}/documents', [ApplicationDocumentController::class, 'index'])->whereNumber('application');
    Route::get('applications/{application}/documents/download', [ApplicationDocumentController::class, 'download'])->whereNumber('application');
    Route::get('documents/{document}/file', [ApplicationDocumentController::class, 'file'])->whereNumber('document');
});

// BDM Officer routes
Route::get('bdm-officers', [BdmOfficerController::class, 'index']);
Route::get('bdm-officers/{id}', [BdmOfficerController::class, 'show']);

Route::group(['middleware' => ['auth:api', CheckUserIsAgent::class]], function () {
    // Auth routes
    Route::withoutMiddleware([CheckUserIsAgent::class])->group(function () {
        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::get('user', [AuthController::class, 'getUser']);
    });

    // Application routes
    Route::apiResource('applications', ApplicationController::class);

    // Application documents: only the owning agent can change them
    Route::post('applications/{application}/documents', [ApplicationDocumentController::class, 'store'])->whereNumber('application');
    Route::patch('documents/{document}', [ApplicationDocumentController::class, 'update'])->whereNumber('document');
    Route::post('documents/{document}/replace', [ApplicationDocumentController::class, 'replace'])->whereNumber('document');
    Route::delete('documents/{document}', [ApplicationDocumentController::class, 'destroy'])->whereNumber('document');

    // Dashboard routes
    Route::prefix('dashboard')->group(function () {
        Route::get('/stats', [DashboardController::class, 'stats']);
        Route::get('/applications-trend', [DashboardController::class, 'applicationsTrend']);
        Route::get('/applications-status', [DashboardController::class, 'applicationsStatus']);
        Route::get('/monthly-applications', [DashboardController::class, 'monthlyApplications']);
        Route::get('/recent-activity', [DashboardController::class, 'recentActivity']);
        Route::get('/country-distribution', [DashboardController::class, 'countryDistribution']);
    });

    // Student routes
    Route::prefix('students')->group(function () {
        Route::get('/', [StudentController::class, 'index']);
        Route::get('/{id}', [StudentController::class, 'show']);
        Route::post('/', [StudentController::class, 'store']);
        Route::post('/validate', [StudentController::class, 'validateStudent']);
        Route::patch('/{id}', [StudentController::class, 'update']);
    });
});

// Admin routes
Route::group(['middleware' => ['auth:api', CheckUserIsCounselor::class], 'prefix' => 'admin'], function () {
    Route::prefix('dashboard')->group(function () {
        Route::get('/stats', [AdminDashboardController::class, 'stats']);
        Route::get('/applications-trend', [AdminDashboardController::class, 'applicationsTrend']);
        Route::get('/applications-status', [AdminDashboardController::class, 'applicationsStatus']);
        Route::get('/monthly-applications', [AdminDashboardController::class, 'monthlyApplications']);
        Route::get('/monthly-agent-registration', [AdminDashboardController::class, 'monthlyAgentRegistration']);
        Route::get('/recent-activity', [AdminDashboardController::class, 'recentActivity']);
        Route::get('/country-distribution', [AdminDashboardController::class, 'countryDistribution']);
    });

    Route::prefix('students')->group(function () {
        Route::get('/', [AdminStudentController::class, 'index']);
        Route::get('/{id}', [AdminStudentController::class, 'show']);
    });

    // Document checklist: document types, study levels and what each level requires
    Route::get('document-checklist', [AdminDocumentChecklistController::class, 'index']);
    Route::post('document-types', [AdminDocumentChecklistController::class, 'storeType']);
    Route::patch('document-types/{id}', [AdminDocumentChecklistController::class, 'updateType'])->whereNumber('id');
    Route::post('study-levels', [AdminDocumentChecklistController::class, 'storeLevel']);
    Route::patch('study-levels/{id}', [AdminDocumentChecklistController::class, 'updateLevel'])->whereNumber('id');

    Route::prefix('agents')->group(function () {
        Route::get('/', [AdminAgentController::class, 'index']);
        Route::post('/send_contract', [AdminAgentController::class, 'sendContract']);
        Route::post('/confirm_contract_sent', [AdminAgentController::class, 'confirmContractSent']);
    });

    Route::apiResource('applications', AdminApplicationController::class)->names([
        'index' => 'admin.applications.index',
        'show' => 'admin.applications.show',
        'store' => 'admin.applications.store',
        'update' => 'admin.applications.update',
        'destroy' => 'admin.applications.destroy',
    ]);
});
