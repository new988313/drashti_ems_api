<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RolesController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\EmpInOutContoller;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\LeaveController;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::group([
    'prefix' => 'auth'
], function ($router) {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/refresh', [AuthController::class, 'refresh']);
});

Route::group([
    'middleware' => 'api',
], function ($router) {
    // User api routes
    Route::get('/users', [UserController::class, 'getUsers']);
    Route::post('/users/assign-role', [ UserController::class, 'assignRole'] );
    Route::post('/users/remove-role', [ UserController::class, 'removeRole'] );
    Route::put('/users/update/{userId}', [ UserController::class, 'updateUser'] );
    Route::get('/users/me', [ UserController::class, 'getAuthUser']);
    Route::post('/users/create', [ UserController::class, 'createUser']);
    Route::delete('/users/remove/{id}', [ UserController::class, 'removeUser'] );
    Route::get('/users/get-attendence/{month}', [UserController::class, 'getAttendence']);
    Route::get('/users/{userId}', [UserController::class, 'getSingleUser']);

    // Roles api routes
    Route::post('/role', [ RolesController::class, 'createRole']);
    Route::get('/role', [ RolesController::class, 'getRoles'] );
    Route::put('/role/{roleId}', [ RolesController::class, 'updateRole'] );
    Route::put('/role/assign-permission/{roleId}', [ RolesController::class, 'assignPermission'] );
    Route::put('/role/remove-permission/{roleId}', [ RolesController::class, 'removePermission'] );
    Route::delete('/role/remove/{id}', [ RolesController::class, 'removeRole'] );


    // Permission api routes
    Route::post('/permission',  [ PermissionController::class, 'createPermission']);
    Route::get('/permission', [ PermissionController::class, 'getPermissions']);
    Route::put('/permission/{permissionId}', [ PermissionController::class, 'updatePermission']);
    Route::post('/assign-permission', [ PermissionController::class, 'assignPermission'] );
    Route::delete('/permission/remove/{id}', [ PermissionController::class, 'removePermission'] );

    // Attendence api routes
    Route::post('/emp/in-time',  [ EmpInOutContoller::class, 'empInTime']);
    Route::post('/emp/out-time',  [ EmpInOutContoller::class, 'empOutTime']);

    // Media api routes
    Route::post('/upload', [ MediaController::class, 'uploadFile']);
    Route::post('/remove-file', [ MediaController::class, 'removeFile']);

    // Holiday-Leave api routes
    Route::post('/holiday-leave',  [ LeaveController::class, 'createHoliDayLeave']);
    Route::get('/holiday-leave',  [ LeaveController::class, 'getHoliDayLeave']);
    Route::put('/holiday-leave/{leaveId}',  [ LeaveController::class, 'updateHoliDayLeave']);
    Route::delete('/holiday-leave/{leaveId}',  [ LeaveController::class, 'removeHoliDayLeave']);

    // EMP-Leave api routes
    Route::post('/leave',  [ LeaveController::class, 'createLeaveTicket']);
    Route::get('/leave',  [ LeaveController::class, 'getLeaveTickets']);
    Route::put('/leave/update-status/{leaveId}',  [ LeaveController::class, 'updateLeaveTicketStatus']);

    // Cron routes
    Route::get('/cron/calculate-working-hrs', [ UserController::class, 'calculateWorkingHrs']);
});