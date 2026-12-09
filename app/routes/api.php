<?php

use App\Http\Controllers\Api\CheckoutController;
use App\Http\Controllers\Api\ClientLogController;
use App\Http\Controllers\Api\DeliveryQuoteController;
use App\Http\Controllers\Api\OrderLookupController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductViewController;
use App\Http\Controllers\Api\StoreConfigController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

/*
| Customer API of one store: /api/s/{slug}/... . The middleware binds the
| store before any controller runs, so every query and settings read below
| belongs to the store named in the URL.
*/
$storeApi = function (): void {
    Route::get('/store-config', [StoreConfigController::class, 'index']);
    Route::post('/delivery-quote', DeliveryQuoteController::class)->middleware('throttle:10,1');
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products/view', [ProductViewController::class, 'store'])->middleware('throttle:60,1');
    Route::post('/orders', [CheckoutController::class, 'store'])->middleware('throttle:10,1');
    Route::post('/orders/lookup/otp', [OrderLookupController::class, 'requestOtp'])->middleware('throttle:5,1');
    Route::post('/orders/lookup', [OrderLookupController::class, 'show'])->middleware('throttle:10,1');
};

Route::prefix('s/{store}')->middleware('resolve.store')->group($storeApi);

/*
| Legacy customer API of the default store. Kept for the existing catalog
| while the frontend moves to the per-store URLs.
*/
Route::group([], $storeApi);

Route::post('/client-logs', [ClientLogController::class, 'store'])->middleware('throttle:30,1');
