<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DesignationController;
use App\Http\Controllers\DynamicFormsDataController;
use App\Http\Controllers\EmpInOutContoller;
use App\Http\Controllers\EmployeeBdyController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\ExperienceController;
use App\Http\Controllers\FormsController;
use App\Http\Controllers\GenericLetterController;
use App\Http\Controllers\JobController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationIconController;
use App\Http\Controllers\OfferLetterController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\QualificationController;
use App\Http\Controllers\ResignLetterController;
use App\Http\Controllers\RolesController;
use App\Http\Controllers\ScreenshotController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TimeEntryController;
use App\Http\Controllers\UpcomingEventController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\EmailTemplateController;
use App\Http\Controllers\TaskManagementController;
use App\Http\Controllers\ProjectsController;
use App\Http\Controllers\ProjectIssuesController;
use App\Http\Controllers\ChatController;
use Illuminate\Support\Facades\Route;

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
    'prefix' => 'auth',
], function ($router) {
    Route::post('/login', [AuthController::class, 'login'])->name('login');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/refresh', [AuthController::class, 'refresh'])->name('refresh');
});



Route::group([
    'middleware' => 'api',
], function ($router) {
    // User api routes
    Route::get('/users', [UserController::class, 'getUsers'])->name('user.getusers');
    Route::post('/users/assign-role', [UserController::class, 'assignRole']); 
    Route::post('/users/remove-role', [UserController::class, 'removeRole']);
    Route::put('/users/update/{userId}', [UserController::class, 'updateUser']);
    Route::get('/users/me', [UserController::class, 'getAuthUser']);
    Route::post('/users/create', [UserController::class, 'createUser']);
    Route::delete('/users/remove/{id}', [UserController::class, 'removeUser']);
    Route::post('/toggle-role/{userId}', [UserController::class, 'toggleRole']);
    Route::get('/current-user-role', [UserController::class, 'getCurrentUserRole']);
    Route::get('/users/get-attendence/{month}/{year}', [UserController::class, 'getAttendence']);
    // Route::get('/users/get-working-duration/{month}/{year}', [UserController::class, 'getWorkingDuration']);
    Route::get('/users/{userId}', [UserController::class, 'getSingleUser']);
    Route::put('/users/add-salary/{userId}', [UserController::class, 'addSalary']);
    Route::get('/user/salary/{month}/{year}/{userId}', [UserController::class, 'getSalarySlip']);
    Route::get('/salarypdf/{userId}', [UserController::class, 'generatePdfSalary']);
    Route::get('/user/getalldatasalary', [UserController::class, 'getalldatasalary']);
    Route::get('/user/getalldatasalarybyid/{month}/{year}/{userId}', [UserController::class, 'getSalarySlipsById']);
    Route::get('/viewsalarypdf/{userId}', [UserController::class, 'viewPdfSalary']);
    // Route::get('/working-duration/all-users/{month}/{year}', [UserController::class, 'getAllUsersWorkingDuration']);
    Route::delete('/salary-slip/{id}', [UserController::class, 'deleteSalarySlip']);
    Route::get('/calculate-working-days/{month}', [UserController::class, 'getWorkingDays']);
    Route::put('/update/userstatus', [UserController::class, 'UpdateuserStatus']);
    Route::get('/salarypdf/{userId}', [UserController::class, 'generatePdfSalary']);
    Route::get('/view-salary-pdf/{userId}', [UserController::class, 'viewPdfSalary']);
    Route::get('/download-salary-slip/{salarySlipId}', [UserController::class, 'downloadSalarySlip']);
    Route::get('/view-salary-slip/{salarySlipId}', [UserController::class, 'viewSalarySlip']);
    Route::get('/logged-user-image', [UserController::class, 'getLoggedUserImage']);
    Route::get('/logged-user-image/{id}', [UserController::class, 'getUserImageById']);
    Route::get('/user/permissions', [UserController::class, 'getAuthUserPermissions']);

    //Working Duration apis admin and employee side
    Route::get('/working-duration/all-users/{month}/{year}', [EmpInOutContoller::class, 'getAllUsersWorkingDurationadmin']);
    Route::get('/users/get-working-duration/{month}/{year}', [EmpInOutContoller::class, 'getWorkingDurationemployee']);

    // forget password routes
    Route::post('/send-otp', [AuthController::class, 'sendOtp']);
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);

    // Roles api routes
    Route::post('/role', [RolesController::class, 'createRole']);
    Route::get('/role', [RolesController::class, 'getRoles']);
    Route::put('/role/{roleId}', [RolesController::class, 'updateRole']);
    Route::put('/role/assign-permission/{roleId}', [RolesController::class, 'assignPermission']);
    Route::put('/role/remove-permission/{roleId}', [RolesController::class, 'removePermission']);
    Route::delete('/role/remove/{id}', [RolesController::class, 'removeRole']);
    Route::get('/roles/{id}', [RolesController::class, 'getRoleById']);

    // Permission api routes
    Route::get('/get/permissions', [PermissionController::class, 'get_permissions']);
    Route::post('/permission', [PermissionController::class, 'createPermission']);
    Route::get('/permission', [PermissionController::class, 'getPermissions']);
    Route::put('/permission/{permissionId}', [PermissionController::class, 'updatePermission']);
    Route::post('/assign-permission', [PermissionController::class, 'assignPermission']);
    Route::delete('/permission/remove/{id}', [PermissionController::class, 'removePermission']);

    // Attendence api routes
    Route::post('/emp/in-time', [EmpInOutContoller::class, 'empInTime']);
    Route::post('/emp/out-time', [EmpInOutContoller::class, 'empOutTime']);
    Route::get('/emp/totalDurationTime/{userId}', [EmpInOutContoller::class, 'totalDuration']);
    Route::get('/emp/totalDurationTime/show/{userId}', [EmpInOutContoller::class, 'totalDurationallinoutenter']);
    Route::get('/unapproved-in-out-data', [EmpInOutContoller::class, 'getUnapprovedInOutData']);
    Route::get('/all-users-daily-report/{day}/{month}/{year}', [EmpInOutContoller::class, 'getAllUsersDailyReport']);
    Route::get('/user-daily-report/{userId}/{day}/{month}/{year}', [EmpInOutContoller::class, 'getUserDailyReport']);
    Route::get('/user-monthly-report/{month}/{year}', [EmpInOutContoller::class, 'getAllUserMonthlyReport']);
    Route::get('/monthly-report/{userId}/{month}/{year}', [EmpInOutContoller::class, 'getUserMonthlyReport']);
    
    // In routes/api.php
    Route::get('/emp/monthly-work-hours/{userId}', [EmpInOutContoller::class, 'getMonthlyWorkHours']);
   
    Route::get('/get-working-hours-alert-status/{userId}', [EmpInOutContoller::class, 'getWorkingHoursAlertStatus']);
    Route::post('/set-working-hours-alert-status/{userId}', [EmpInOutContoller::class, 'setWorkingHoursAlertStatus']);
    Route::get('/get-user-working-hours/{userId}', [EmpInOutContoller::class, 'getUserWorkingHours']);
    Route::post('/set-user-working-hours/{userId}', [EmpInOutContoller::class, 'setUserWorkingHours']);

    // Media api routes
    Route::post('/upload', [MediaController::class, 'uploadFile']);
    Route::post('/remove-file', [MediaController::class, 'removeFile']);

    // Holiday-Leave api routes
    Route::post('/holiday-leave', [LeaveController::class, 'createHoliDayLeave']);
    Route::get('/holiday-leave', [LeaveController::class, 'getHoliDayLeave']);
    Route::get('/holiday-leave/{leaveId}', [LeaveController::class, 'getHoliDayLeaveById']);
    Route::put('/holiday-leave/{leaveId}', [LeaveController::class, 'updateHoliDayLeave']);
    Route::delete('/holiday-leave/{leaveId}', [LeaveController::class, 'removeHoliDayLeave']);

    // EMP-Leave api routes
    Route::post('/leave', [LeaveController::class, 'createLeaveTicket']);
    Route::get('/leave', [LeaveController::class, 'getLeaveTickets']);
    Route::get('/allleave', [LeaveController::class, 'getallLeaveTickets']);
    Route::put('/leave/update-status/{leaveId}', [LeaveController::class, 'updateLeaveTicketStatus']);
    Route::get('/leave/edit-status/{leaveId}', [LeaveController::class, 'editLeaveTicketStatus']);
    Route::put('/leave-ticket/{leaveId}', [LeaveController::class, 'updateLeaveTicket']);

    // Cron routes
    Route::get('/cron/calculate-working-hrs', [UserController::class, 'calculateWorkingHrs']);
    Route::get('/cron/add-salaryslip', [UserController::class, 'addSalarySlip']);
    Route::get('/cron/run-salary-cron', [UserController::class, 'runSalaryCron']);
    Route::get('/cron-logs', [UserController::class, 'getCronLogs']);
    Route::delete('/cron-logs/delete/{id}', [UserController::class, 'deleteCronLog']);

    //Events api routes
    Route::get('/event/{month}/{year}', [EventController::class, 'getEvent']);
    Route::get('/event/{id}', [EventController::class, 'getEventById']);
    Route::post('/event', [EventController::class, 'createEvent']);
    Route::put('/event/{id}', [EventController::class, 'updateEvent']);
    Route::delete('/event/{id}', [EventController::class, 'deleteEvent']);
    Route::delete('/removeEventImage/{id}/{key}', [EventController::class, 'removeImage']);

    // UpcomingEvent api routes
    Route::get('/upcomingevent', [UpcomingEventController::class, 'getUpcomingEvent']);
    Route::get('/upcomingevent/{id}', [UpcomingEventController::class, 'getUpcomingEventById']);
    Route::post('/upcomingevent', [UpcomingEventController::class, 'createUpcomingEvent']);
    Route::post('/uploadEventFile', [UpcomingEventController::class, 'uploadFile']);
    Route::put('/upcomingevent/{id}', [UpcomingEventController::class, 'updateUpcomingEvent']);
    Route::delete('/upcomingevent/{id}', [UpcomingEventController::class, 'deleteUpcomingEvent']);
    Route::post('/removeEventFile', [UpcomingEventController::class, 'removeFile']);

    //route job
    Route::post('/job/create', [JobController::class, 'create']);
    Route::get('/job/show', [JobController::class, 'show']);
    Route::get('/job/show/{id}', [JobController::class, 'showbyid']);
    Route::put('/job/update/{id}', [JobController::class, 'update']);
    Route::get('/job/delete/{id}', [JobController::class, 'delete']);

    //route screenshot
    Route::post('/screenshot/save', [ScreenshotController::class, 'savescreenshot']);
    Route::get('/screenshot/remove/{id}', [ScreenshotController::class, 'removescreenshot']);
    Route::get('/screenshot/show', [ScreenshotController::class, 'showScreenshot']);
    Route::post('/screenshot/upload', [ScreenshotController::class, 'uploadscreenshot']);
    Route::get('/screenshot/show/{user_id}', [ScreenshotController::class, 'showScreenshotbyid']);

    //route experience
    Route::post('/experience/create', [ExperienceController::class, 'create']);
    Route::put('/experience/update/{id}', [ExperienceController::class, 'update']);
    Route::get('/experience/show/{id}', [ExperienceController::class, 'showbyid']);
    Route::get('/experience/show', [ExperienceController::class, 'show']);
    Route::get('/experience/delete/{id}', [ExperienceController::class, 'delete']);

    //route qualification
    Route::post('/qualification/create', [QualificationController::class, 'create']);
    Route::put('/qualification/update/{id}', [QualificationController::class, 'update']);
    Route::get('/qualification/show', [QualificationController::class, 'show']);
    Route::get('/qualification/show/{id}', [QualificationController::class, 'showbyid']);
    Route::get('/qualification/delete/{id}', [QualificationController::class, 'delete']);

    //route employeebdynotification
    Route::get('/employeebdynotification/show', [EmployeeBdyController::class, 'show']);

    //route timeEntry
    Route::get('/timeEntry/show', [TimeEntryController::class, 'show']);
    Route::post('/timeEntry/addtime/{userId}', [TimeEntryController::class, 'addtime']);
    Route::put('/time-entry/{userId}/{timeEntryId}', [TimeEntryController::class, 'edittime']);
    Route::get('/timeEntry/show/{id}', [TimeEntryController::class, 'showbyId']);
    Route::put('/timeEntry/updateStatus/{id}', [TimeEntryController::class, 'UpdateStatus']);

    //Offer -letter
    Route::put('/offer-letters/{offerLetterId}', [OfferLetterController::class, 'editLetter']);
    Route::delete('/offer-letters/{offerLetterId}', [OfferLetterController::class, 'forceDeleteLetter']);
    Route::get('/offer-letter-view-pdf/{offerLetterId}', [OfferLetterController::class, 'viewOfferLetterPDF']);
    Route::post('/offerLetter', [OfferLetterController::class, 'addLetter']);
    Route::get('/offer-letterdo/{offerLetterId}', [OfferLetterController::class, 'generateOfferLetterPDF']);
    Route::get('/offer/letter', [OfferLetterController::class, 'getAllLetters']);
    Route::get('/offer/previewofferletter/{offerLetterId}', [OfferLetterController::class, 'Previewofferletter']);

    // Template
    Route::post('/template', [TemplateController::class, 'addTemplate']);
    Route::get('/templates', [TemplateController::class, 'getAllTemplates']);
    Route::get('/download-offer-letter/{offerLetterId}', [TemplateController::class, 'download']);
    Route::get('/download-resign-letter/{resignLetterId}', [TemplateController::class, 'downloadResignLetter']);
    Route::get('/view-offer-letter/{offerLetterId}', [TemplateController::class, 'viewofferletterbytemplate']);
    Route::get('/view-resign-letter/{resignLetterId}', [TemplateController::class, 'viewResignLetter']);
    Route::put('/update/templatestatus', [TemplateController::class, 'updateTemplateStatus']);
    Route::put('/templates/{id}', [TemplateController::class, 'updateTemplate']);
    Route::get('/templates/{id}', [TemplateController::class, 'getTemplateById']);
    Route::delete('/template/{id}', [TemplateController::class, 'deleteTemplate']);

    // resign-letter
    Route::post('/resignLetter', [ResignLetterController::class, 'addLetter']);
    Route::put('/resign-letters/{resignLetterId}', [ResignLetterController::class, 'editLetter']);
    Route::delete('/resign-letters/{resignLetterId}', [ResignLetterController::class, 'forceDeleteLetter']);
    Route::get('/resign-letterdo/{resignLetterId}', [ResignLetterController::class, 'generateResignLetterPDF']);
    Route::get('/resign-letters', [ResignLetterController::class, 'getAllLetters']);
    Route::get('/resign-letterview/{resignLetterId}', [ResignLetterController::class, 'viewResignLetterPDF']);
    // Route::put('/resign-letter/{resignLetterId}/update-status', [ResignLetterController::class, 'updateResignLetterStatus']);
    Route::put('/resign-letter/update-status/{resignLetterId}', [ResignLetterController::class, 'updateResignLetterStatus']);

    // Notification apis
    Route::get('/notifications/{id}', [NotificationController::class, 'fetchUserNotifications']);
    Route::get('/notifications', [NotificationController::class, 'fetchAllNotifications']);
    Route::get('/admin/notifications', [NotificationController::class, 'fetchAdminNotifications']);
    Route::get('/admin/readednotifications', [NotificationController::class, 'ReadedAdminNotifications']);
    Route::get('/employee/notifications', [NotificationController::class, 'fetchEmployeeNotifications']);
    Route::get('/employee/readednotifications', [NotificationController::class, 'ReadedEmployeeNotifications']);
    Route::post('/notifications/{notificationId}', [NotificationController::class, 'markNotificationAsRead']);
    Route::post('/notifications/view/{notificationId}', [NotificationController::class, 'markNotificationAsView']);
    Route::get('/get-notification-icons', [NotificationIconController::class, 'index']);
    Route::post('/notification-icons', [NotificationIconController::class, 'store']);

    // // Run CreatePermissionsCommand
    // Route::get('/run-create-permissions-command', function () {
    //     Artisan::call('command:create-permission');
    //     return 'CreatePermissionsCommand executed successfully.';
    // });

    Route::delete('/empinout/force-delete/{id}', [EmpInOutContoller::class, 'forceDeleteEmpInOut']);
    Route::get('/calculate-working-hours', [EmpInOutContoller::class, 'calculateWorkingHours']);
    Route::get('/generate-salarycron', [UserController::class, 'salarycron']);

    // Route::get('/get-ip', [AuthController::class, 'getIp']);
    // Route::get('/getclientip', [AuthController::class, 'getclientIp']);

    // Working hours and leave balance apis
    Route::post('/save-working-hours', [UserController::class, 'saveWorkingHours']);
    Route::get('/working-hours', [UserController::class, 'getWorkingHours']);

    Route::post('/save-leave-balance', [LeaveController::class, 'saveLeaveBalances']);
    Route::get('/get-leave-balance', [LeaveController::class, 'getLeaveBalance']);
    Route::get('/leave-balances', [UserController::class, 'getAllLeaveBalances']);
    Route::get('/leave-balances/user/{userId}', [UserController::class, 'getLeaveBalanceByUserId']);

    // Route::get('/leave-tickets/{userId}/{dateRange}', [LeaveController::class, 'getLeaveTicketsByUserId']);

    // User Profile view apis
    Route::get('/leave-tickets/{userId}/{month}/{year}', [LeaveController::class, 'getLeaveTicketsByUserIdAndMonth']);
    Route::get('/user-report/{userId}/{dateRange}', [EmpInOutContoller::class, 'getUserReportByDateRange']);
    Route::post('/getUserReportByDateRange/{userId}', [EmpInOutContoller::class, 'getUserReportByDateRangebyinput']);
    Route::get('/getUserReportByDateRange/{userId}/{startDay}/{startMonth}/{startYear}/{endDay}/{endMonth}/{endYear}', [EmpInOutContoller::class, 'getUserReportByDateRangefrom']);

    // Route::get('/calculate-working-hours', [EmpInOutContoller::class, 'calculateWorkingHours']);
    // Route::get('/generate-salarycron', [UserController::class, 'salarycron']);

    Route::get('/user-timezone-datetime', [EmpInOutContoller::class, 'getUserTimezoneDateTime']);
    Route::get('/time-entries/{userId}/{day}/{month}/{year}', [TimeEntryController::class, 'ShowMissingTimeEntriesById']);
    Route::get('/time-entry-showbyid/{userId}', [TimeEntryController::class, 'showbyseprate']);

    Route::post('/save-sections-order', [UserController::class, 'saveSectionsOrder']);
    Route::get('/get-sections-order', [UserController::class, 'getSectionsOrder']);

    // Dynamic Letters Apis
    Route::post('/letters/{type}', [GenericLetterController::class, 'addLetter']);
    Route::get('/letters/{type}', [GenericLetterController::class, 'getAllLetters']);
    Route::get('/download/{letterId}/{type}', [TemplateController::class, 'downloadnew']);
    Route::get('/view/{letterId}/{type}', [TemplateController::class, 'view']);
    Route::delete('/dynamicletters/{id}', [GenericLetterController::class, 'deleteLetter']);

    // Salary Details sheet apis
    Route::get('/salary-details/download/{month}/{year}', [UserController::class, 'calculateAndDownloadSalaryDetails']);
    Route::get('/leave/{userId}/{month}/{year}', [UserController::class, 'getUserLeaveDays']);

    // Designation apis
    Route::post('/designation/create', [DesignationController::class, 'create']);
    Route::get('/designation/show', [DesignationController::class, 'show']);
    Route::get('/designation/showbyid/{id}', [DesignationController::class, 'showById']);
    Route::put('/designation/update/{id}', [DesignationController::class, 'update']);
    Route::delete('/designation/delete/{id}', [DesignationController::class, 'delete']);

    // Department apis
    Route::post('/department/create', [DepartmentController::class, 'create']);
    Route::get('/department/show', [DepartmentController::class, 'show']);
    Route::get('/department/showbyid/{id}', [DepartmentController::class, 'showById']);
    Route::put('/department/update/{id}', [DepartmentController::class, 'update']);
    Route::delete('/department/delete/{id}', [DepartmentController::class, 'delete']);

    Route::get('/getLeaveAndAbsentStatus', [UserController::class, 'getLeaveAndAbsentStatus']);
    Route::post('/mark-all-read', [NotificationController::class, 'markAllNotificationsAsRead']);

    Route::post('/mark-fetched-employee-read', [NotificationController::class, 'markFetchedEmployeeNotificationsAsRead']);
    Route::post('/mark-fetched-admin-read', [NotificationController::class, 'markFetchedAdminNotificationsAsRead']);

    Route::post('/employee-read-type-wise/{type}', [NotificationController::class, 'markFetchedEmployeeNotificationsAsReadByType']);
    Route::post('/admin-read-type-wise/{type}', [NotificationController::class, 'markFetchedAdminNotificationsAsReadByType']);

    //forms
    Route::post('/add-form', [FormsController::class, 'addForms']);
    Route::get('/getforms', [FormsController::class, 'getAllForms']);
    Route::get('/get-formbyID/{id}', [FormsController::class, 'getFormById']);
    Route::put('/update-form/{id}', [FormsController::class, 'updateForm']);
    Route::delete('/delete-form/{id}', [FormsController::class, 'deleteForm']);

    // Dynamic Forms Apis
    Route::post('/forms/{formname}', [DynamicFormsDataController::class, 'addFormData']);
    Route::get('/getallforms/{formname}', [DynamicFormsDataController::class, 'getAllForms']);
    Route::delete('/dynamicforms-delete/{id}', [DynamicFormsDataController::class, 'deleteForm']);
    Route::get('/getFormsByUserId/{userId}', [DynamicFormsDataController::class, 'getFormsByUserId']);
    Route::get('/forms', [DynamicFormsDataController::class, 'getAllUserForms']);
    Route::put('/update/reviewformstatus', [UserController::class, 'Reviewformupdate']);

    Route::get('/generate-salary-slips-for-logged-users', [UserController::class, 'generatePdfSalaryForAllLoggedUsers']);
    Route::put('/update/NotificationStatus', [UserController::class, 'NotificationStatus']);
    Route::put('/update/BreakNotificationStatus', [UserController::class, 'BreakNotificationStatus']);

    Route::get('/remind-clock', [EmpInOutContoller::class, 'remindUserToClock']);
    Route::post('/set-do-not-disturb', [EmpInOutContoller::class, 'setDoNotDisturbTimes']);
    Route::get('/get-do-not-disturb-times', [EmpInOutContoller::class, 'getDoNotDisturbTimes']);
    Route::get('/frequent-latecomers', [EmpInOutContoller::class, 'getFrequentLatecomers']);
    Route::get('/long-breaks', [EmpInOutContoller::class, 'getLongBreaks']);
    Route::get('/daily-attendance-stats', [EmpInOutContoller::class, 'getDailyAttendanceStats']);
    Route::get('/employee-presence-map', [EmpInOutContoller::class, 'getEmployeePresenceMap']);

    // Email template apis 
    Route::post('/addemailtemplate', [EmailTemplateController::class, 'addEmailTemplate']);
    Route::put('/updatemailtemplate/{id}', [EmailTemplateController::class, 'updateEmailTemplate']);
    Route::get('/emailtemplatebyid/{id}', [EmailTemplateController::class, 'getEmailTemplateById']);
    Route::delete('/deleteemailtemplate/{id}', [EmailTemplateController::class, 'deleteEmailTemplate']);
    Route::get('/emailtemplates', [EmailTemplateController::class, 'getAllEmailTemplates']);
    Route::put('/updateemailtemplatestatus', [EmailTemplateController::class, 'updateEmailTemplateStatus']);


    // Task Management Apis
    Route::post('/create-task', [TaskManagementController::class, 'createTask']);
    Route::get('/tasks', [TaskManagementController::class, 'getAllTasks']);
    Route::get('/user/tasks', [TaskManagementController::class, 'getTasksByAuthUser']);
    Route::get('/tasks/auth-user', [TaskManagementController::class, 'getTasksForAuthUser']);
    Route::get('/tasks/{taskId}', [TaskManagementController::class, 'getTaskById']);
    Route::put('/Updatetask/{taskId}', [TaskManagementController::class, 'updateTask']);
    Route::delete('/deletetask/{taskId}', [TaskManagementController::class, 'deleteTask']);
    Route::put('/update-task-status/{taskId}', [TaskManagementController::class, 'updateTaskStatus']);
    Route::get('/get-task-update-notifications', [TaskManagementController::class, 'notifyTasksDeadlinePassed']);
    Route::put('/subtask-status/{taskId}', [TaskManagementController::class, 'updateSubTaskStatus']);
    Route::get('/get-activity-logs/{taskId}', [TaskManagementController::class, 'getActivityLogs']);

    // Projects apis
    Route::post('/project/create', [ProjectsController::class, 'create']);
    Route::put('/project/update/{id}', [ProjectsController::class, 'update']);
    Route::get('/project/show', [ProjectsController::class, 'show']);
    Route::get('/project/show/{id}', [ProjectsController::class, 'showbyid']);
    Route::delete('/project/delete/{id}', [ProjectsController::class, 'delete']);
    Route::put('/project/statusupdate/{id}', [ProjectsController::class, 'Projectstatusupdate']);

    Route::post('/chatify/send-message', [ChatController::class, 'sendMessage']);
    Route::get('/chatify/get-message', [ChatController::class, 'getChatHistory']);
    Route::get('/chatify/get-messages', [ChatController::class, 'getMessages']);
    Route::get('/get-user-token', [UserController::class, 'getUserToken']);

    Route::get('/clock-in-events', [EmpInOutContoller::class, 'getRecentClockIns']);


    Route::get('/get-status-colors', [UserController::class, 'getStatusColors']);
    Route::post('/working-hours/status-colors', [UserController::class, 'updateStatusColors']);
    Route::post('/working-hours/carry-forward-expiry', [UserController::class, 'saveCarryForwardExpiry']);
    
    Route::get('/salary-cron/{month}/{year}', [UserController::class, 'salaryCronForMonthYear']);


Route::prefix('projects/{project}')->group(function () {
    Route::get('issues', [ProjectIssuesController::class, 'index']);
    Route::post('issues', [ProjectIssuesController::class, 'store']);
    Route::patch('issues/{issue}', [ProjectIssuesController::class, 'update']);
    Route::delete('issues/{issue}', [ProjectIssuesController::class, 'destroy']);
    Route::post('issues/{issue}/comments', [ProjectIssuesController::class, 'storeComment']);
    Route::patch('issues/{issue}/comments/{comment}', [ProjectIssuesController::class, 'updateComment']);
    Route::delete('issues/{issue}/comments/{comment}', [ProjectIssuesController::class, 'destroyComment']);
});

Route::prefix('projects/{project}')->group(function () {
    // Updates
    Route::get('updates', [ProjectsController::class, 'updates']);
    Route::post('updates', [ProjectsController::class, 'storeUpdate']);
    Route::get('updates/latest', [ProjectsController::class, 'latestUpdate']); // optional

    // Update comments
    Route::post('updates/{update}/comments', [ProjectsController::class, 'storeUpdateComment']);
    Route::patch('updates/{update}/comments/{comment}', [ProjectsController::class, 'updateUpdateComment']);   // NEW
    Route::delete('updates/{update}/comments/{comment}', [ProjectsController::class, 'deleteUpdateComment']);  // NEW

    // Activity + timeline
    Route::get('activities', [ProjectsController::class, 'activity']);
    Route::get('timeline', [ProjectsController::class, 'timeline']);

    // Issues activity/comments
   // AFTER
Route::get('issues/{issue}/activity', [ProjectIssuesController::class, 'activity']);
    // Route::post('issues/{issue}/comments', [ProjectsController::class, 'storeIssueComment']);

    // Resources
    Route::get('resources', [ProjectsController::class, 'resourcesIndex']);   // list
    Route::post('resources', [ProjectsController::class, 'resourcesStore']);  // create
    Route::delete('resources/{resource}', [ProjectsController::class, 'resourcesDestroy']); // delete
    Route::post('resources/upload', [ProjectsController::class, 'resourcesUpload']);
});

    Route::post('/user/theme-preference', [UserController::class, 'saveThemePreference']);
    Route::get('/user/theme-preference', [UserController::class, 'getThemePreference']);



});
