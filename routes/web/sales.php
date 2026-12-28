<?php

use App\Http\Controllers\Sales\PosController;
use App\Http\Controllers\Sales\QuoteController;
use App\Http\Controllers\Sales\SaleController;
use App\Http\Controllers\Sales\SaleReturnController;
use Illuminate\Support\Facades\Route;

// Módulo Ventas (POS)
// Quien solo puede vender entra al punto de venta y ve únicamente sus ventas.
Route::prefix('admin/sales')->name('sales.')->middleware('check-permission:sales.view,sales.create')->group(function () {
    Route::get('/', [SaleController::class, 'index'])->name('index');

    // Punto de venta y sus consultas en vivo
    Route::prefix('pos')->name('pos')->middleware('check-permission:sales.create')->group(function () {
        Route::get('/', [PosController::class, 'index']);
        Route::get('/clients', [PosController::class, 'clients'])->name('.clients');
        Route::post('/clients', [PosController::class, 'storeClient'])->name('.clients.store');
        Route::get('/clients/{client}', [PosController::class, 'client'])->name('.client');
        Route::post('/quote', [PosController::class, 'quote'])->name('.quote');
        Route::get('/stock', [PosController::class, 'stock'])->name('.stock');
    });

    Route::post('/', [SaleController::class, 'store'])->name('store')->middleware('check-permission:sales.create');
    Route::get('/{sale}', [SaleController::class, 'show'])->name('show');
    Route::post('/{sale}/void', [SaleController::class, 'void'])->name('void')->middleware('check-permission:sales.void');
});

// Cotizaciones: se arman en el punto de venta
Route::prefix('admin/quotes')->name('quotes.')->middleware('check-permission:quotes.view')->group(function () {
    Route::get('/', [QuoteController::class, 'index'])->name('index');
    Route::post('/', [QuoteController::class, 'store'])->name('store')->middleware('check-permission:quotes.create');
    Route::get('/{quote}', [QuoteController::class, 'show'])->name('show');
    Route::post('/{quote}/void', [QuoteController::class, 'void'])->name('void')->middleware('check-permission:quotes.delete');
});

// Devoluciones de clientes
Route::prefix('admin/returns')->name('returns.')->middleware('check-permission:returns.view')->group(function () {
    Route::get('/', [SaleReturnController::class, 'index'])->name('index');
    Route::get('/find', [SaleReturnController::class, 'find'])->name('find')->middleware('check-permission:returns.create');
    Route::get('/sale/{sale}', [SaleReturnController::class, 'create'])->name('create')->middleware('check-permission:returns.create');
    Route::post('/sale/{sale}', [SaleReturnController::class, 'store'])->name('store')->middleware('check-permission:returns.create');
    Route::get('/{return}', [SaleReturnController::class, 'show'])->name('show');
});

// Gift cards: se venden aquí y se usan con su código en el punto de venta
Route::prefix('admin/gift-cards')->name('gift-cards.')->middleware('check-permission:gift-cards.view')->group(function () {
    Route::get('/', [\App\Http\Controllers\Sales\GiftCardController::class, 'index'])->name('index');
    Route::get('/create', [\App\Http\Controllers\Sales\GiftCardController::class, 'create'])->name('create')->middleware('check-permission:gift-cards.create');
    Route::get('/clients', [\App\Http\Controllers\Sales\GiftCardController::class, 'clients'])->name('clients')->middleware('check-permission:gift-cards.create');
    Route::post('/', [\App\Http\Controllers\Sales\GiftCardController::class, 'store'])->name('store')->middleware('check-permission:gift-cards.create');
    // Lotes de tarjetas impresas por adelantado (sin activar hasta venderlas o regalarlas).
    Route::get('/lotes', [\App\Http\Controllers\Sales\GiftCardController::class, 'batches'])->name('batches.index');
    Route::get('/lotes/create', [\App\Http\Controllers\Sales\GiftCardController::class, 'batchCreate'])->name('batches.create')->middleware('check-permission:gift-cards.create');
    Route::post('/lotes', [\App\Http\Controllers\Sales\GiftCardController::class, 'batchStore'])->name('batches.store')->middleware('check-permission:gift-cards.create');
    Route::get('/lotes/{batch}/print', [\App\Http\Controllers\Sales\GiftCardController::class, 'batchPrint'])->name('batches.print');
    Route::post('/lotes/{batch}/void-pending', [\App\Http\Controllers\Sales\GiftCardController::class, 'batchVoidPending'])->name('batches.void-pending')->middleware('check-permission:gift-cards.delete');
    Route::post('/{giftCard}/activate', [\App\Http\Controllers\Sales\GiftCardController::class, 'activate'])->name('activate')->middleware('check-permission:gift-cards.create');
    Route::get('/{giftCard}', [\App\Http\Controllers\Sales\GiftCardController::class, 'show'])->name('show');
    Route::get('/{giftCard}/print', [\App\Http\Controllers\Sales\GiftCardController::class, 'print'])->name('print');
    Route::delete('/{giftCard}', [\App\Http\Controllers\Sales\GiftCardController::class, 'destroy'])->name('destroy')->middleware('check-permission:gift-cards.delete');
});
