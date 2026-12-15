<?php

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\LearnerAttendanceController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Controllers\ScannerDeviceController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// ---------- Public ----------

Route::view('/privacy', 'privacy')->name('privacy');

// Installing the site on a phone (the service worker itself is public/sw.js).
Route::get('/manifest.webmanifest', [PwaController::class, 'manifest'])->name('manifest');
Route::get('/home', [PwaController::class, 'home'])->name('home');

// ---------- Signed out only ----------

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'login'])->name('login');
    Route::post('/login', [AuthController::class, 'authenticate'])->name('login.attempt')->middleware('throttle:login');
    Route::get('/login/two-factor', [TwoFactorController::class, 'challenge'])->name('login.two-factor');
    Route::post('/login/two-factor', [TwoFactorController::class, 'verifyChallenge'])->name('login.two-factor.verify')->middleware('throttle:login');

    // Registration: an emailed link proves the address before the account is made.
    Route::get('/signup', [AuthController::class, 'signup'])->name('signup');
    Route::post('/signup', [AuthController::class, 'sendSignupLink'])->name('signup.send')->middleware('throttle:email-links');
    Route::get('/signup/complete/{employee}', [AuthController::class, 'completeSignupForm'])->name('signup.complete')->middleware('signed');
    Route::post('/signup/complete/{employee}', [AuthController::class, 'completeSignup'])->name('signup.store')->middleware(['signed', 'throttle:login']);
    Route::get('/signup/learner/{student}', [AuthController::class, 'completeLearnerSignupForm'])->name('signup.learner')->middleware('signed');
    Route::post('/signup/learner/{student}', [AuthController::class, 'completeLearnerSignup'])->name('signup.learner.store')->middleware(['signed', 'throttle:login']);
    Route::get('/signup/parent', [AuthController::class, 'completeParentSignupForm'])->name('signup.parent')->middleware('signed');
    Route::post('/signup/parent', [AuthController::class, 'completeParentSignup'])->name('signup.parent.store')->middleware(['signed', 'throttle:login']);

    // Forgotten password (the email link points to password.reset)
    Route::get('/forgot-password', [AuthController::class, 'forgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->name('password.email')->middleware('throttle:email-links');
    Route::get('/reset-password/{token}', [AuthController::class, 'resetPasswordForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('password.update')->middleware('throttle:login');

    // Accounts made before registration links still confirm their email this way.
    Route::post('/email/resend', [AuthController::class, 'resendVerification'])->name('verification.send')->middleware('throttle:email-links');
});

Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
    ->name('verification.verify')
    ->middleware(['signed', 'throttle:login']);

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// ---------- Everyone signed in ----------

Route::middleware(['auth', 'active', 'two-factor'])->group(function () {
    Route::get('/account/password', [AuthController::class, 'changePasswordForm'])->name('password.change');
    Route::post('/account/password', [AuthController::class, 'changePassword'])->name('password.change.update');
    Route::get('/account/two-factor', [TwoFactorController::class, 'show'])->name('two-factor');
    Route::post('/account/two-factor/start', [TwoFactorController::class, 'start'])->name('two-factor.start');
    Route::post('/account/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm')->middleware('throttle:login');
    Route::post('/account/two-factor/disable', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
    Route::post('/account/two-factor/recovery-codes', [TwoFactorController::class, 'newRecoveryCodes'])->name('two-factor.codes');

    // Phone notifications and, for parents, email
    Route::get('/account/notifications', [NotificationController::class, 'show'])->name('notifications');
    Route::post('/account/notifications/subscribe', [NotificationController::class, 'subscribe'])->name('notifications.subscribe');
    Route::post('/account/notifications/unsubscribe', [NotificationController::class, 'unsubscribe'])->name('notifications.unsubscribe');
    Route::post('/account/notifications/test', [NotificationController::class, 'test'])->name('notifications.test')->middleware('throttle:6,1');
    Route::post('/account/notifications/email', [NotificationController::class, 'email'])->name('notifications.email');
    Route::delete('/account/notifications/devices/{id}', [NotificationController::class, 'forget'])->name('notifications.forget');

    // Employees: their own DTR
    Route::middleware('can:employee')->group(function () {
        Route::get('/my/dtr', [AttendanceController::class, 'myDtr'])->name('my.dtr');
        Route::get('/my/dtr/print', [AttendanceController::class, 'myDtrPrint'])->name('my.dtr.print');
        Route::post('/my/dtr/certify', [AttendanceController::class, 'certify'])->name('my.dtr.certify');
        Route::post('/my/leave-requests', [LeaveRequestController::class, 'store'])->name('my.leave.store');
        Route::post('/my/leave-requests/{id}/cancel', [LeaveRequestController::class, 'cancel'])->name('my.leave.cancel');
    });

    // Learners: their own gate attendance
    Route::get('/my/attendance', [LearnerAttendanceController::class, 'mine'])->name('my.attendance')->middleware('can:student');

    // Parents and guardians: their children's attendance
    Route::get('/family', [LearnerAttendanceController::class, 'family'])->name('family')->middleware('can:family');

    // Advisers (their sections) and staff (every section)
    Route::middleware('can:learners')->group(function () {
        Route::get('/learners/attendance', [LearnerAttendanceController::class, 'section'])->name('learners.attendance');
        Route::get('/learners/attendance/export', [LearnerAttendanceController::class, 'export'])->name('learners.export');
    });

    // ---------- Admins and timekeepers ----------

    Route::middleware('can:staff')->group(function () {
        Route::get('/', [DashboardController::class, 'index'])->name('welcome');
        Route::get('/dashboard/recent', [AttendanceController::class, 'recent'])->name('dashboard.recent');
        Route::get('/dashboard/status', [AttendanceController::class, 'status'])->name('dashboard.status');

        Route::get('/employee', [EmployeeController::class, 'employee'])->name('employee');
        Route::get('/students', [StudentController::class, 'index'])->name('students');

        Route::get('/attendance/morning', [AttendanceController::class, 'morning'])->name('morning');
        Route::get('/attendance/afternoon', [AttendanceController::class, 'afternoon'])->name('afternoon');

        Route::get('/dtr', [AttendanceController::class, 'dtr'])->name('dtr');
        Route::get('/dtr/export', [AttendanceController::class, 'export'])->name('dtr.export');
        Route::get('/dtr/{id}', [AttendanceController::class, 'dtrRecord'])->name('dtr.record');
        Route::get('/dtr/{id}/print', [AttendanceController::class, 'dtrPrint'])->name('dtr.print');
        Route::post('/dtr/{id}/correct', [AttendanceController::class, 'correct'])->name('dtr.correct');
        Route::post('/dtr/{id}/verify', [AttendanceController::class, 'verify'])->name('dtr.verify');
        Route::post('/dtr/{id}/unverify', [AttendanceController::class, 'unverify'])->name('dtr.unverify');
        Route::post('/dtr/{id}/leave', [LeaveController::class, 'store'])->name('leave.store');
        Route::delete('/leave/{leave}', [LeaveController::class, 'destroy'])->name('leave.destroy');
        Route::get('/leave-requests', [LeaveRequestController::class, 'index'])->name('leave.requests');
        Route::post('/leave-requests/{id}/approve', [LeaveRequestController::class, 'approve'])->name('leave.requests.approve');
        Route::post('/leave-requests/{id}/reject', [LeaveRequestController::class, 'reject'])->name('leave.requests.reject');

        Route::get('/holidays', [HolidayController::class, 'index'])->name('holidays');
        Route::post('/holidays', [HolidayController::class, 'store'])->name('holidays.store');
        Route::delete('/holidays/{id}', [HolidayController::class, 'destroy'])->name('holidays.destroy');

        Route::get('/event', [EventController::class, 'event'])->name('event');
        Route::get('/event/eventmodify', [EventController::class, 'modify'])->name('modify');
        Route::post('/savingevent', [EventController::class, 'saveEvent'])->name('saveEvent');
        Route::patch('/updateevent/{id}', [EventController::class, 'update'])->name('event.update');
        Route::delete('/deleteevent/{id}', [EventController::class, 'delete'])->name('event.delete');
    });

    // ---------- Admins only ----------

    Route::middleware('can:admin')->group(function () {
        Route::get('/employee/qrcards', [EmployeeController::class, 'qrCards'])->name('employee.qrcards');
        Route::post('/acceptMember', [EmployeeController::class, 'saveEmployee'])->name('saveEmployee');
        Route::patch('/update/{id}', [EmployeeController::class, 'update'])->name('employee.update');
        Route::post('/employee/{id}/deactivate', [EmployeeController::class, 'deactivate'])->name('employee.deactivate');
        Route::post('/employee/{id}/reactivate', [EmployeeController::class, 'reactivate'])->name('employee.reactivate');
        Route::post('/employee/{id}/replace-card', [EmployeeController::class, 'replaceCard'])->name('employee.replaceCard');
        Route::delete('/delete/{id}', [EmployeeController::class, 'delete'])->name('employee.delete');

        Route::get('/students/qrcards', [StudentController::class, 'qrCards'])->name('students.qrcards');
        Route::get('/students/template', [StudentController::class, 'template'])->name('students.template');
        Route::post('/students', [StudentController::class, 'store'])->name('students.store');
        Route::post('/students/import', [StudentController::class, 'import'])->name('students.import');
        Route::patch('/students/{id}', [StudentController::class, 'update'])->name('students.update');
        Route::post('/students/{id}/deactivate', [StudentController::class, 'deactivate'])->name('students.deactivate');
        Route::post('/students/{id}/reactivate', [StudentController::class, 'reactivate'])->name('students.reactivate');
        Route::post('/students/{id}/replace-card', [StudentController::class, 'replaceCard'])->name('students.replaceCard');

        Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules');
        Route::post('/schedules', [ScheduleController::class, 'store'])->name('schedules.store');
        Route::patch('/schedules/{id}', [ScheduleController::class, 'update'])->name('schedules.update');
        Route::delete('/schedules/{id}', [ScheduleController::class, 'destroy'])->name('schedules.destroy');

        Route::get('/users', [UserController::class, 'index'])->name('users');
        Route::patch('/users/{username}', [UserController::class, 'update'])->name('users.update');
        Route::post('/users/{username}/reset-two-factor', [UserController::class, 'resetTwoFactor'])->name('users.reset-two-factor');

        Route::get('/devices', [ScannerDeviceController::class, 'index'])->name('devices');
        Route::post('/devices', [ScannerDeviceController::class, 'store'])->name('devices.store');
        Route::post('/devices/{id}/code', [ScannerDeviceController::class, 'newCode'])->name('devices.code');
        Route::post('/devices/{id}/revoke', [ScannerDeviceController::class, 'revoke'])->name('devices.revoke');

        Route::get('/history', [AuditController::class, 'index'])->name('audit');
    });
});
