<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\userController;
use App\Http\Controllers\empController;
use App\Http\Controllers\attendController;
use App\Http\Controllers\eventController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// GUEST ONLY (login / registration)

Route::middleware('guestonly')->group(function () {
    Route::get('/login', [userController::class, 'login'])->name('login');
    Route::post('/checkEmail', [userController::class, 'checkEmail'])->name('checkEmail')->middleware('throttle:login');
    Route::post('/userAuth', [userController::class, 'userAuth'])->name('userAuth')->middleware('throttle:login');
    Route::get('/signup', [userController::class, 'signup'])->name('signup');
    Route::post('/acceptRegistration', [userController::class, 'saveRegistration'])->name('saveRegistration')->middleware('throttle:email-links');

    // Forgotten password (the email link points to password.reset)
    Route::get('/forgot-password', [userController::class, 'forgotPassword'])->name('password.request');
    Route::post('/forgot-password', [userController::class, 'sendResetLink'])->name('password.email')->middleware('throttle:email-links');
    Route::get('/reset-password/{token}', [userController::class, 'resetPasswordForm'])->name('password.reset');
    Route::post('/reset-password', [userController::class, 'resetPassword'])->name('password.update')->middleware('throttle:login');

    Route::post('/email/resend', [userController::class, 'resendVerification'])->name('verification.send')->middleware('throttle:email-links');
});

// The link in the registration email (signed, so it can't be forged or edited)
Route::get('/email/verify/{id}/{hash}', [userController::class, 'verifyEmail'])
    ->name('verification.verify')
    ->middleware(['signed', 'throttle:login']);

Route::get('/logout', [userController::class, 'logout'])->name('logout');

// ADMIN ONLY (everything else)

Route::middleware('admin')->group(function () {

    // DASHBOARD
    Route::get('/', [userController::class, 'welcome'])->name('welcome');

    // ACCOUNT
    Route::get('/account/password', [userController::class, 'changePasswordForm'])->name('password.change');
    Route::post('/account/password', [userController::class, 'changePassword'])->name('password.change.update');
    Route::get('/dashboard/recent', [attendController::class, 'recent'])->name('dashboard.recent');
    Route::get('/dashboard/status', [attendController::class, 'status'])->name('dashboard.status');

    // EMPLOYEES
    Route::get('/employee', [empController::class, 'employee'])->name('employee');
    Route::get('/employee/qrcards', [empController::class, 'qrCards'])->name('employee.qrcards');
    Route::post('/acceptMember', [empController::class, 'saveEmployee'])->name('saveEmployee');
    Route::patch('/update/{id}', [empController::class, 'update'])->name('employee.update');
    Route::delete('/delete/{id}', [empController::class, 'delete'])->name('employee.delete');

    // ATTENDANCE
    Route::get('/attendance/morning', [attendController::class, 'morning'])->name('morning');
    Route::get('/attendance/afternoon', [attendController::class, 'afternoon'])->name('afternoon');
    Route::get('/dtr', [attendController::class, 'dtr'])->name('dtr');
    Route::get('/dtr/{id}', [attendController::class, 'dtrRecord'])->name('dtr.record');
    Route::get('/dtr/{id}/print', [attendController::class, 'dtrPrint'])->name('dtr.print');

    // EVENTS
    Route::get('/event', [eventController::class, 'event'])->name('event');
    Route::get('/event/eventmodify', [eventController::class, 'modify'])->name('modify');
    Route::get('/event/details/{id}', [eventController::class, 'details'])->name('event.details');
    Route::post('/savingevent', [eventController::class, 'saveEvent'])->name('saveEvent');
    Route::patch('/updateevent/{id}', [eventController::class, 'update'])->name('event.update');
    Route::delete('/deleteevent/{id}', [eventController::class, 'delete'])->name('event.delete');
});
