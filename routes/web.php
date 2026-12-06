<?php

use App\Http\Controllers\ActionController;
use App\Http\Controllers\ActionControllerGet;
use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AgentControllerGet;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CollectorControllerGet;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DealController;
use App\Http\Controllers\DealControllerGet;
use App\Http\Controllers\JwtRefreshController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadControllerGet;
use App\Http\Controllers\PasskeyController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectControllerGet;
use App\Http\Controllers\RoleChangeRequestController;
use App\Http\Controllers\SecurityAlertController;
use App\Http\Controllers\TwoFactorSetupController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UnitControllerGet;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserControllerGet;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPasskeys\Http\Controllers\AuthenticateUsingPasskeyController;
use Spatie\LaravelPasskeys\Http\Controllers\GeneratePasskeyAuthenticationOptionsController;

Route::get('/', [AuthController::class, 'showLoginPage'])
    ->name('home');

Route::post('/auth/refresh', JwtRefreshController::class)
    ->middleware('throttle:10,1')
    ->name('auth.refresh');

Route::get('/dashboard', [AuthController::class, 'dashboard'])
    ->middleware('auth')
    ->name('dashboard');

Route::middleware('auth')->controller(TwoFactorSetupController::class)->group(function () {
    Route::get('/two-factor/setup', 'show')->name('two-factor.setup');
    Route::post('/two-factor/setup/confirm-password', 'confirmPassword')
        ->middleware('throttle:two-factor-enrollment-password')
        ->name('two-factor.setup.confirm-password');
    Route::post('/two-factor/setup', 'store')
        ->middleware('throttle:two-factor-enrollment-confirmation')
        ->name('two-factor.setup.store');
});

Route::middleware(['auth', 'role:admin'])->controller(DashboardController::class)->group(function () {
    Route::get('/admin/dashboard', 'index')->name('adminDashboard');
    Route::get('/admin/activity-log', [ActivityLogController::class, 'index'])->name('admin.activity-log');
    Route::patch('/admin/security-alerts/{securityAlert}/acknowledge', [SecurityAlertController::class, 'acknowledge'])
        ->name('admin.security-alerts.acknowledge');
    Route::patch('/admin/security-alerts/{securityAlert}/resolve', [SecurityAlertController::class, 'resolve'])
        ->name('admin.security-alerts.resolve');
});

Route::middleware(['auth', 'role:admin'])->controller(RoleChangeRequestController::class)->group(function () {
    Route::get('/admin/role-change-requests', 'adminIndex')->name('admin.role-change-requests.index');
    Route::put('/admin/role-change-requests/{roleChangeRequest}/approve', 'approve')->name('admin.role-change-requests.approve');
    Route::put('/admin/role-change-requests/{roleChangeRequest}/reject', 'reject')->name('admin.role-change-requests.reject');
});

Route::middleware(['auth', 'role:supervisor'])->controller(RoleChangeRequestController::class)->group(function () {
    Route::get('/supervisor/role-change-requests', 'supervisorIndex')->name('supervisor.role-change-requests.index');
    Route::post('/supervisor/role-change-requests', 'store')->name('supervisor.role-change-requests.store');
});

// User Controllers
Route::middleware(['auth', 'role:admin'])->controller(UserController::class)->group(function () {

    Route::post('/createUser', 'createUser')->name('createUser');
    Route::put('/updateUser/{user}', 'updateUser')->name('updateUser');

    Route::put('/updateRole/{user}', 'updateRole')->name('updateRole');
    Route::put('/deleteUser/{user}', 'deleteUser')->name('deleteUser');
    Route::put('/deleteInactiveUser/{user}', 'deleteInactiveUser')->name('deleteInactiveUser');
    Route::put('/changeSupervisors', 'changeSupervisors')->name('changeSupervisors');
});

Route::middleware(['auth', 'role:admin'])->controller(UserControllerGet::class)->group(function () {
    Route::get('/admin/team', 'index')->name('team.index');
});

Route::middleware(['auth', 'verified', 'role:admin'])->controller(PasskeyController::class)->group(function () {
    Route::get('/admin/passkeys', 'index')->name('admin.passkeys.index');
    Route::get('/admin/passkeys/options', 'options')->name('admin.passkeys.options');
    Route::post('/admin/passkeys', 'store')->name('admin.passkeys.store');
    Route::delete('/admin/passkeys/{passkeyId}', 'destroy')->name('admin.passkeys.destroy');
});

// Auth Controllers
Route::middleware('guest')->controller(AuthController::class)->group(function () {
    Route::get('/login', 'showLoginPage')->name('show.loginPage');
    Route::post('/login', 'handleLogin')->middleware('throttle:login')->name('login');
});

Route::get('/account/unlock/{user}', [AuthController::class, 'unlock'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('account.unlock');

Route::get('/passkeys/authentication-options', GeneratePasskeyAuthenticationOptionsController::class)
    ->middleware(['guest', 'throttle:10,1'])
    ->name('passkeys.authentication_options');

Route::post('/passkeys/authenticate', AuthenticateUsingPasskeyController::class)
    ->middleware(['guest', 'throttle:10,1'])
    ->name('passkeys.login');

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->controller(PasswordChangeController::class)->group(function () {
    Route::get('/password/change', 'edit')->name('password.change');
    Route::put('/password/change', 'update')
        ->middleware('throttle:password-change')
        ->name('password.change.update');
    Route::get('/password/change/verify', 'verify')->name('password.change.verify');
    Route::post('/password/change/verify', 'confirm')
        ->middleware('throttle:password-change')
        ->name('password.change.confirm');
});

// Lead Controllers
Route::middleware(['auth', 'role:admin,supervisor', 'request.body-limit', 'throttle:lead-reads'])->controller(LeadControllerGet::class)->group(function () {
    Route::get('/getLeads', 'getLeads')->name('admin.pipeline');
    Route::get('/admin/leads', 'index')->name('leads');
    Route::get('/supervisor/leads', 'supervisorLeads')->name('supervisor.leads');
});

Route::middleware(['auth', 'role:admin,supervisor', 'request.body-limit', 'throttle:lead-writes'])->controller(LeadController::class)->group(function () {
    Route::post('/createlead', 'createLead')->name('createLead');
    Route::put('/updateLead/{lead}', 'updateLead')->name('updateLead');
    Route::put('/updateLeadStatus/{lead}', 'updateLeadStatus')->name('updateLeadStatus');
    Route::delete('/deleteLead/{lead}', 'deleteLead')->name('deleteLead');
    Route::delete('/deleteInactiveLead/{lead}', 'deleteInactiveLead')->name('deleteInactiveLead');
});

// Project Controllers
Route::middleware(['auth', 'role:admin', 'request.body-limit', 'throttle:project-reads'])->controller(ProjectControllerGet::class)->group(function () {
    Route::get('/getProjects', 'getProjects')->name('getProjects');
    Route::get('/projects/{project}/edit', 'edit')->name('projects.edit');
});

Route::middleware(['auth', 'role:admin', 'request.body-limit', 'throttle:project-writes'])->controller(ProjectController::class)->group(function () {
    Route::post('/createProject', 'createProject')->name('createProject');
    Route::put('/updateProject/{project}', 'updateProject')->name('updateProject');
    Route::delete('/deleteProject/{project}', 'deleteProject')->name('deleteProject');
});

// Unit Controllers
Route::middleware(['auth', 'role:admin', 'request.body-limit', 'throttle:unit-reads'])->controller(UnitControllerGet::class)->group(function () {
    Route::get('/admin/unit', 'getUnits')->name('admin.units');
});

Route::middleware(['auth', 'role:admin', 'request.body-limit', 'throttle:unit-writes'])->controller(UnitController::class)->group(function () {
    Route::post('/createUnit', 'createUnit')->name('createUnit');
    Route::put('/updateUnit/{unit}', 'updateUnit')->name('updateUnit');
    Route::delete('/deleteUnit/{unit}', 'deleteUnit')->name('deleteUnit');
});

// Deal Controllers
Route::middleware(['auth', 'role:admin', 'request.body-limit', 'throttle:deal-writes'])->controller(DealController::class)->group(function () {
    Route::post('/createDeal/{lead}', 'createDeal')->name('createDeal');
    Route::put('/updateDeal/{deal}', 'updateDeal')->name('updateDeal');
    Route::delete('/deleteDeal/{deal}', 'deleteDeal')->name('deleteDeal');
    Route::put('/updateDealPaymentStatus/{deal}', 'updateDealPaymentStatus')->name('updateDealPaymentStatus');
});

Route::middleware(['auth', 'role:admin', 'request.body-limit', 'throttle:deal-reads'])->controller(DealControllerGet::class)->group(function () {
    Route::get('/admin/deal', 'getDeals')->name('admin.deals');
});

// Action Controllers
Route::middleware(['auth', 'role:admin', 'request.body-limit', 'throttle:action-writes'])->controller(ActionController::class)->group(function () {
    Route::post('/createAction/{lead}', 'createAction')->name('createAction');
    Route::put('/updateAction/{action}', 'updateAction')->name('updateAction');
    Route::delete('/deleteAction/{action}', 'deleteAction')->name('deleteAction');
    Route::put('/updateActionActivity/{action}', 'updateActionActivity')->name('updateActionActivity');
});

Route::middleware(['auth', 'role:admin,supervisor', 'request.body-limit', 'throttle:action-writes'])->controller(ActionController::class)->group(function () {
    Route::put('/updateActionStatus/{action}', 'updateActionStatus')->name('updateActionStatus');
});

Route::middleware(['auth', 'role:admin,supervisor', 'request.body-limit', 'throttle:action-reads'])->controller(ActionControllerGet::class)->group(function () {
    Route::get('/admin/actions', 'getActions')->name('admin.actions');
    Route::get('/supervisor/actions', 'getActions')->middleware('role:supervisor')->name('supervisor.actions');
});

Route::middleware(['auth', 'role:agent', 'request.body-limit'])->controller(AgentControllerGet::class)->group(function () {
    Route::get('/agent/leads', 'getAgentLeads')->middleware('throttle:lead-reads')->name('agent.leads');
    Route::get('/agent/deals', 'getAgentDeals')->middleware('throttle:deal-reads')->name('agent.deals');
    Route::get('/agent/actions', 'getAgentActions')->middleware('throttle:action-reads')->name('agent.actions');
});

Route::middleware(['auth', 'role:collector', 'request.body-limit'])->controller(CollectorControllerGet::class)->group(function () {
    Route::get('/collector/deals', 'getCollectorDeals')->middleware('throttle:deal-reads')->name('collector.deals');
});

Route::get('/test-filebase', function () {

    Storage::disk('filebase')->put(
        'test/connection.txt',
        'Filebase connection successful!'
    );

    return 'Filebase connection successful!';
});

require __DIR__.'/settings.php';
