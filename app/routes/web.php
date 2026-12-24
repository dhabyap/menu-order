<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\StoreSettingsController;
use App\Http\Controllers\Api\OrderLookupController;
use App\Http\Controllers\CheckoutSuccessController;
use App\Models\Store;
use App\Services\EventLogger;
use App\Support\CurrentStore;
use App\Support\LegacyStoreRedirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Addresses from before multi-store. Tracking links already sent over WhatsApp
// must keep working, so they are forwarded to the store that owns the order.
Route::get('/', fn (Request $request) => LegacyStoreRedirect::to($request, ''));
Route::get('/track', fn (Request $request) => LegacyStoreRedirect::to($request, '/track'));
Route::get('/track/{token}', fn (Request $request, string $token) => LegacyStoreRedirect::toOrder($request, '/track/', $token))
    ->middleware('throttle:30,1');
Route::get('/checkout/success/{token}', fn (Request $request, string $token) => LegacyStoreRedirect::toOrder($request, '/checkout/success/', $token))
    ->middleware('throttle:30,1');

Route::get('/admin/login', [AuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('admin.login.post');
Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');

Route::middleware(['auth:admin', 'admin.store', 'log.activity'])->prefix('admin')->group(function () {
    Route::get('/', [DashboardController::class, 'index']);
    Route::post('/settings', [StoreSettingsController::class, 'update'])->name('admin.settings.update');

    Route::get('/orders', [OrderController::class, 'index'])->name('admin.orders.index');
    Route::get('/orders/table', [OrderController::class, 'table'])->name('admin.orders.table');
    Route::get('/orders/export', [OrderController::class, 'export'])->name('admin.orders.export');
    Route::get('/backups', [App\Http\Controllers\Admin\BackupController::class, 'index'])->middleware('platform.admin')->name('admin.backups.index');
    Route::post('/backups/now', function () {
        $exitCode = \Artisan::call(\App\Console\Commands\BackupDatabase::class);

        if ($exitCode !== 0) {
            EventLogger::fail('backup.failed', [
                'trigger' => 'web',
                'exit_code' => $exitCode,
                'user' => auth('admin')->check() ? auth('admin')->user()->email : null,
            ]);
            return response()->json([], 500);
        }

        EventLogger::success('backup.completed', [
            'trigger' => 'web',
            'filename' => 'unknown (Artisan exit 0)',
        ]);
        return response()->json(['message' => 'Backup selesai.']);
    })->middleware('platform.admin')->name('admin.backups.now');
    Route::get('/backups/download/{filename}', [App\Http\Controllers\Admin\BackupController::class, 'download'])->middleware('platform.admin')->name('admin.backups.download');
    Route::get('/orders/{id}', [OrderController::class, 'show'])->whereNumber('id')->name('admin.orders.show');
    Route::patch('/orders/{id}/status', [OrderController::class, 'update'])->whereNumber('id')->name('admin.orders.update');

    Route::post('/products', [ProductController::class, 'store'])->name('admin.products.create');
    Route::put('/products/{id}', [ProductController::class, 'update'])->whereNumber('id')->name('admin.products.update');
    Route::patch('/products/{id}', [ProductController::class, 'toggle'])->whereNumber('id')->name('admin.products.toggle');
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])->whereNumber('id')->name('admin.products.delete');

    Route::get('/categories', [CategoryController::class, 'index'])->name('admin.categories.index');
    Route::post('/categories', [CategoryController::class, 'store'])->name('admin.categories.store');
    Route::put('/categories/{id}', [CategoryController::class, 'update'])->whereNumber('id')->name('admin.categories.update');
    Route::delete('/categories/{id}', [CategoryController::class, 'destroy'])->whereNumber('id')->name('admin.categories.destroy');
    Route::post('/categories/merge', [CategoryController::class, 'merge'])->name('admin.categories.merge');
    Route::patch('/categories/reorder', [CategoryController::class, 'reorder'])->name('admin.categories.reorder');

    Route::get('/activity-log', [App\Http\Controllers\Admin\ActivityLogController::class, 'index'])->name('admin.activity-log');
    Route::get('/system-log', [App\Http\Controllers\Admin\ActivityLogController::class, 'systemLog'])->name('admin.system-log');
    Route::patch('/products/reorder', [ProductController::class, 'reorder'])->name('admin.products.reorder');
});

// Shop pages. Last on purpose: the first segment is any store's slug.
Route::middleware('store')->prefix('{store}')->where(['store' => Store::SLUG_PATTERN])->group(function () {
    Route::get('/', fn () => view('catalog', ['settings' => CurrentStore::settings()->all()]))->name('store.home');

    // Order confirmation page. Keyed by the private tracking token (not the short
    // order code) so the page never exposes customer data to a guessable URL.
    Route::get('/checkout/success/{token}', CheckoutSuccessController::class)
        ->middleware('throttle:30,1')
        ->name('checkout.success');

    Route::get('/track', [OrderLookupController::class, 'showForm'])->name('track.form');
    Route::get('/track/{token}', [OrderLookupController::class, 'showPublic'])
        ->middleware('throttle:30,1')
        ->name('track.public');
});
