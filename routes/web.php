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
    Route::post('/checkEmail', [userController::class, 'checkEmail'])->name('checkEmail');
    Route::post('/userAuth', [userController::class, 'userAuth'])->name('userAuth');
    Route::get('/signup', [userController::class, 'signup'])->name('signup');
    Route::post('/acceptRegistration', [userController::class, 'saveRegistration'])->name('saveRegistration');
});

Route::get('/logout', [userController::class, 'logout'])->name('logout');

// ADMIN ONLY (everything else)

Route::middleware('admin')->group(function () {

    // DASHBOARD
    Route::get('/', [userController::class, 'welcome'])->name('welcome');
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
    Route::get('/get-data-for-table', [attendController::class, 'dtrData'])->name('dtr.data');

    // EVENTS
    Route::get('/event', [eventController::class, 'event'])->name('event');
    Route::get('/event/eventmodify', [eventController::class, 'modify'])->name('modify');
    Route::get('/event/details/{id}', [eventController::class, 'details'])->name('event.details');
    Route::post('/savingevent', [eventController::class, 'saveEvent'])->name('saveEvent');
    Route::patch('/updateevent/{id}', [eventController::class, 'update'])->name('event.update');
    Route::delete('/deleteevent/{id}', [eventController::class, 'delete'])->name('event.delete');
});
