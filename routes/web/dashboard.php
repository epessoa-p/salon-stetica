<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

// Manual de uso: cada usuario ve solo los temas de lo que puede usar.
Route::get('/admin/manual', [\App\Http\Controllers\ManualController::class, 'index'])->name('manual.index');
