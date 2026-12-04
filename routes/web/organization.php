<?php

use App\Http\Controllers\Organization\BranchController;
use App\Http\Controllers\Organization\MyCompanyController;
use App\Http\Controllers\Organization\PaymentMethodController;
use App\Http\Controllers\Organization\SettingController;
use Illuminate\Support\Facades\Route;

// Módulo Organización: Sucursales
Route::prefix('admin/branches')->name('branches.')->middleware('check-permission:branches.view')->group(function () {
    Route::get('/', [BranchController::class, 'index'])->name('index');
    Route::get('/create', [BranchController::class, 'create'])->name('create')->middleware('check-permission:branches.create');
    Route::post('/', [BranchController::class, 'store'])->name('store')->middleware('check-permission:branches.create');
    Route::get('/{branch}', [BranchController::class, 'show'])->name('show');
    Route::get('/{branch}/edit', [BranchController::class, 'edit'])->name('edit')->middleware('check-permission:branches.edit');
    Route::put('/{branch}', [BranchController::class, 'update'])->name('update')->middleware('check-permission:branches.edit');
    Route::delete('/{branch}', [BranchController::class, 'destroy'])->name('destroy')->middleware('check-permission:branches.delete');
});

// Métodos de pago (catálogo configurable por empresa)
Route::prefix('admin/payment-methods')->name('payment-methods.')
    ->middleware('check-permission:payment-methods.view')->group(function () {
        Route::get('/', [PaymentMethodController::class, 'index'])->name('index');
        Route::get('/create', [PaymentMethodController::class, 'create'])->name('create')->middleware('check-permission:payment-methods.create');
        Route::post('/', [PaymentMethodController::class, 'store'])->name('store')->middleware('check-permission:payment-methods.create');
        Route::post('/seed-defaults', [PaymentMethodController::class, 'seedDefaults'])->name('seed-defaults')->middleware('check-permission:payment-methods.create');
        Route::get('/{paymentMethod}/edit', [PaymentMethodController::class, 'edit'])->name('edit')->middleware('check-permission:payment-methods.edit');
        Route::put('/{paymentMethod}', [PaymentMethodController::class, 'update'])->name('update')->middleware('check-permission:payment-methods.edit');
        Route::delete('/{paymentMethod}', [PaymentMethodController::class, 'destroy'])->name('destroy')->middleware('check-permission:payment-methods.delete');
    });

// Preferencias de la empresa (moneda, impuestos, facturación, folios)
Route::prefix('admin/settings')->name('settings.')
    ->middleware('check-permission:settings.view')->group(function () {
        Route::get('/', [SettingController::class, 'edit'])->name('edit');
        Route::put('/', [SettingController::class, 'update'])->name('update')->middleware('check-permission:settings.edit');
    });

// Mi empresa (datos de la propia empresa, sin pasar por Plataforma)
Route::prefix('admin/my-company')->name('my-company.')
    ->middleware('check-permission:my-company.view')->group(function () {
        Route::get('/', [MyCompanyController::class, 'edit'])->name('edit');
        Route::put('/', [MyCompanyController::class, 'update'])->name('update')->middleware('check-permission:my-company.edit');
    });

// Tipos de cambio del día (salones que cobran en varias monedas)
Route::prefix('admin/exchange-rates')->name('exchange-rates.')->middleware('check-permission:exchange_rates.edit')->group(function () {
    Route::get('/', [\App\Http\Controllers\Finance\ExchangeRateController::class, 'index'])->name('index');
    Route::post('/', [\App\Http\Controllers\Finance\ExchangeRateController::class, 'store'])->name('store');
});
