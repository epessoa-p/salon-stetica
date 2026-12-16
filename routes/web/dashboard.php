<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

// Manual de uso: cada usuario ve solo los temas de lo que puede usar.
Route::get('/admin/manual', [\App\Http\Controllers\ManualController::class, 'index'])->name('manual.index');

// Campanita: avisos del salón y novedades de Glamora (cada uno ve lo que le corresponde).
Route::prefix('admin/notificaciones')->name('notifications.')->group(function () {
    Route::get('/resumen', [\App\Http\Controllers\NotificationController::class, 'summary'])->name('summary');
    Route::get('/panel', [\App\Http\Controllers\NotificationController::class, 'panel'])->name('panel');
    Route::post('/visto', [\App\Http\Controllers\NotificationController::class, 'seen'])->name('seen');
});
Route::get('/admin/novedades', [\App\Http\Controllers\NotificationController::class, 'history'])->name('updates.history');
