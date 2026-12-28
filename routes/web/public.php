<?php

use App\Http\Controllers\PublicCatalogController;
use Illuminate\Support\Facades\Route;

// Catálogo público de cada salón (sin sesión). Ver PublicCatalogController.
Route::prefix('catalogo/{slug}')->name('public-catalog.')
    ->where(['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*'])
    ->middleware('throttle:60,1')
    ->group(function () {
        Route::get('/', [PublicCatalogController::class, 'show'])->name('show');
        Route::get('/pdf', [PublicCatalogController::class, 'pdf'])->name('pdf')->middleware('throttle:10,1');
        Route::get('/qr.png', [PublicCatalogController::class, 'qr'])->name('qr');
    });

// Excel de un reporte pedido desde la app: enlace firmado que vence en minutos
// (lo genera la API para el usuario conectado). Ver ReportController::exportSigned.
Route::get('reportes/excel/{user}', [\App\Http\Controllers\Reports\ReportController::class, 'exportSigned'])
    ->name('reports.export.signed')->middleware(['signed', 'throttle:20,1']);

// Gift card: página pública con vista previa para WhatsApp (el enlace va en el
// mensaje). Se entra solo con el token largo. Ver PublicGiftCardController.
Route::prefix('gc/{token}')->name('gift-card.public')
    ->where(['token' => '[A-Za-z0-9]{40}'])
    ->middleware('throttle:60,1')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\PublicGiftCardController::class, 'show']);
        Route::get('/tarjeta.jpg', [\App\Http\Controllers\PublicGiftCardController::class, 'image'])->name('.image');
    });
