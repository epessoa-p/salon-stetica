<?php

use App\Http\Controllers\Scheduling\AppointmentController;
use App\Http\Controllers\Scheduling\ReminderController;
use Illuminate\Support\Facades\Route;

// Módulo Agenda y Citas
Route::prefix('admin/appointments')->name('appointments.')->middleware('check-permission:appointments.view')->group(function () {
    Route::get('/', [AppointmentController::class, 'index'])->name('index');
    Route::get('/calendar', [AppointmentController::class, 'calendar'])->name('calendar');
    Route::get('/events', [AppointmentController::class, 'events'])->name('events');
    Route::get('/schedule-events', [AppointmentController::class, 'scheduleEvents'])->name('schedule-events');
    Route::get('/team-day', [AppointmentController::class, 'teamDay'])->name('team-day');
    Route::get('/availability', [AppointmentController::class, 'availability'])->name('availability');
    Route::get('/create', [AppointmentController::class, 'create'])->name('create')->middleware('check-permission:appointments.create');
    Route::get('/clients-lookup', [AppointmentController::class, 'clientLookup'])->name('clients-lookup');
    Route::post('/', [AppointmentController::class, 'store'])->name('store')->middleware('check-permission:appointments.create');
    Route::get('/{appointment}/edit', [AppointmentController::class, 'edit'])->name('edit')->middleware('check-permission:appointments.edit');
    Route::put('/{appointment}', [AppointmentController::class, 'update'])->name('update')->middleware('check-permission:appointments.edit');
    Route::post('/{appointment}/status', [AppointmentController::class, 'updateStatus'])->name('status')->middleware('check-permission:appointments.edit');
    Route::delete('/{appointment}', [AppointmentController::class, 'destroy'])->name('destroy')->middleware('check-permission:appointments.delete');
});

// Recordatorios de citas por WhatsApp
Route::get('admin/reminders', [ReminderController::class, 'index'])->name('reminders.index')->middleware('check-permission:reminders.view');
