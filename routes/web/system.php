<?php

use App\Http\Controllers\System\CompanyController;
use App\Http\Controllers\System\PlanController;
use App\Http\Controllers\System\RoleController;
use App\Http\Controllers\System\SubscriptionController;
use App\Http\Controllers\System\SubscriptionPaymentController;
use Illuminate\Support\Facades\Route;

// Módulo Sistema (solo super admin): Empresas, Roles, Planes, Suscripciones

// Empresas
Route::middleware('check-role:super_admin')->prefix('admin/companies')->name('companies.')->group(function () {
    Route::get('/', [CompanyController::class, 'index'])->name('index');
    Route::get('/create', [CompanyController::class, 'create'])->name('create');
    Route::post('/', [CompanyController::class, 'store'])->name('store');
    Route::get('/{company}', [CompanyController::class, 'show'])->name('show');
    Route::get('/{company}/edit', [CompanyController::class, 'edit'])->name('edit');
    Route::put('/{company}', [CompanyController::class, 'update'])->name('update');
    Route::delete('/{company}', [CompanyController::class, 'destroy'])->name('destroy');
    // Nueva contraseña para un usuario del salón (la anterior no se puede ver: se guarda cifrada).
    Route::post('/{company}/users/{user}/password', [CompanyController::class, 'resetPassword'])->name('reset-password');
});

// Roles
Route::prefix('admin/roles')->name('roles.')->group(function () {
    Route::get('/', [RoleController::class, 'index'])->name('index');
    Route::get('/create', [RoleController::class, 'create'])->name('create');
    Route::post('/', [RoleController::class, 'store'])->name('store');
    Route::get('/{role}', [RoleController::class, 'show'])->name('show');
    Route::get('/{role}/edit', [RoleController::class, 'edit'])->name('edit');
    Route::put('/{role}', [RoleController::class, 'update'])->name('update');
    Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
});

// SaaS: Planes
Route::prefix('admin/plans')->name('plans.')->group(function () {
    Route::get('/', [PlanController::class, 'index'])->name('index');
    Route::get('/create', [PlanController::class, 'create'])->name('create');
    Route::post('/', [PlanController::class, 'store'])->name('store');
    Route::get('/{plan}/edit', [PlanController::class, 'edit'])->name('edit');
    Route::put('/{plan}', [PlanController::class, 'update'])->name('update');
    Route::delete('/{plan}', [PlanController::class, 'destroy'])->name('destroy');
});

// SaaS: Suscripciones por empresa
Route::prefix('admin/subscriptions')->name('subscriptions.')->group(function () {
    Route::get('/', [SubscriptionController::class, 'index'])->name('index');
    Route::get('/{company}', [SubscriptionController::class, 'show'])->name('show');
    Route::get('/{company}/edit', [SubscriptionController::class, 'edit'])->name('edit');
    Route::put('/{company}', [SubscriptionController::class, 'update'])->name('update');
    Route::put('/{company}/overrides', [SubscriptionController::class, 'updateOverrides'])->name('overrides');
});

// SaaS: Pagos de suscripción
Route::post('admin/subscriptions/{company}/payments', [SubscriptionPaymentController::class, 'store'])->name('subscription-payments.store');
Route::post('admin/subscription-payments/{payment}/confirm', [SubscriptionPaymentController::class, 'confirm'])->name('subscription-payments.confirm');
Route::post('admin/subscription-payments/{payment}/reject', [SubscriptionPaymentController::class, 'reject'])->name('subscription-payments.reject');
Route::delete('admin/subscription-payments/{payment}', [SubscriptionPaymentController::class, 'destroy'])->name('subscription-payments.destroy');
Route::put('admin/subscription-payments/{payment}/period', [SubscriptionPaymentController::class, 'updatePeriod'])->name('subscription-payments.period');

// Catálogo de monedas (solo super admin): de aquí cada salón elige su moneda base y las que acepta.
Route::middleware('check-role:super_admin')->prefix('admin/currencies')->name('currencies.')->group(function () {
    Route::get('/', [\App\Http\Controllers\System\CurrencyController::class, 'index'])->name('index');
    Route::get('/create', [\App\Http\Controllers\System\CurrencyController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\System\CurrencyController::class, 'store'])->name('store');
    Route::get('/{currency}/edit', [\App\Http\Controllers\System\CurrencyController::class, 'edit'])->name('edit');
    Route::put('/{currency}', [\App\Http\Controllers\System\CurrencyController::class, 'update'])->name('update');
});

// Novedades de Glamora (solo super admin): lo que se anuncia a todas las empresas en la campanita.
Route::middleware('check-role:super_admin')->prefix('admin/system-updates')->name('system-updates.')->group(function () {
    Route::get('/', [\App\Http\Controllers\System\SystemUpdateController::class, 'index'])->name('index');
    Route::get('/create', [\App\Http\Controllers\System\SystemUpdateController::class, 'create'])->name('create');
    Route::post('/', [\App\Http\Controllers\System\SystemUpdateController::class, 'store'])->name('store');
    Route::get('/{systemUpdate}/edit', [\App\Http\Controllers\System\SystemUpdateController::class, 'edit'])->name('edit');
    Route::put('/{systemUpdate}', [\App\Http\Controllers\System\SystemUpdateController::class, 'update'])->name('update');
    Route::delete('/{systemUpdate}', [\App\Http\Controllers\System\SystemUpdateController::class, 'destroy'])->name('destroy');
});

// Datos de prueba: generar y borrar lotes en empresas demo (solo super admin)
Route::middleware('check-role:super_admin')->prefix('admin/demo-data')->name('demo-data.')->group(function () {
    Route::get('/', [\App\Http\Controllers\System\DemoDataController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\System\DemoDataController::class, 'generate'])->name('generate');
    Route::post('/mark', [\App\Http\Controllers\System\DemoDataController::class, 'mark'])->name('mark');
    Route::delete('/batches/{batch}', [\App\Http\Controllers\System\DemoDataController::class, 'destroy'])->name('destroy');
});
