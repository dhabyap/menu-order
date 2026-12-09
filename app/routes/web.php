<?php

use App\Http\Controllers\Admin\AdminAccountController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\StoreController;
use App\Http\Controllers\Admin\StoreSettingsController;
use App\Services\EventLogger;
use App\Support\StoreContext;
use App\Support\StoreSettings;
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

Route::get('/', function () {
    return view('catalog', ['settings' => StoreSettings::forStore()]);
});

Route::get('/track', [App\Http\Controllers\Api\OrderLookupController::class, 'showForm'])->name('track.form');
Route::get('/track/{token}', [App\Http\Controllers\Api\OrderLookupController::class, 'showPublic'])
    ->middleware('throttle:30,1')
    ->name('track.public');

/*
| Public catalog per store: /s/{slug}. Registered last so the slug segment can
| never shadow a static route such as /track or /admin.
*/
Route::prefix('s/{store}')->middleware('resolve.store')->group(function () {
    Route::get('/', function () {
        return view('catalog', [
            'settings' => StoreSettings::forStore(),
            'storeSlug' => StoreContext::model()?->slug,
        ]);
    })->name('store.catalog');

    Route::get('/track', [App\Http\Controllers\Api\OrderLookupController::class, 'showStoreForm'])->name('store.track.form');
    Route::get('/track/{token}', [App\Http\Controllers\Api\OrderLookupController::class, 'showPublic'])
        ->middleware('throttle:30,1')
        ->name('store.track.public');
});

Route::get('/admin/login', [AuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('admin.login.post');
Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');

Route::middleware(['auth:admin', 'active.store', 'log.activity'])->prefix('admin')->group(function () {
    Route::get('/', [DashboardController::class, 'index']);
    Route::post('/settings', [StoreSettingsController::class, 'update'])->name('admin.settings.update');

    Route::post('/stores', [StoreController::class, 'store'])->name('admin.stores.store');
    Route::post('/stores/{id}/activate', [StoreController::class, 'activate'])->whereNumber('id')->name('admin.stores.activate');
    Route::post('/admins', [AdminAccountController::class, 'store'])->name('admin.admins.store');

    Route::get('/orders', [OrderController::class, 'index'])->name('admin.orders.index');
    Route::get('/orders/table', [OrderController::class, 'table'])->name('admin.orders.table');
    Route::get('/orders/export', [OrderController::class, 'export'])->name('admin.orders.export');
    Route::get('/backups', [App\Http\Controllers\Admin\BackupController::class, 'index'])->name('admin.backups.index');
    Route::post('/backups/now', function (\App\Support\ActiveStore $activeStore) {
        $storeId = $activeStore->id();
        $exitCode = \Artisan::call(\App\Console\Commands\BackupDatabase::class, ['--store' => $storeId]);

        if ($exitCode !== 0) {
            EventLogger::fail('backup.failed', [
                'trigger' => 'web',
                'exit_code' => $exitCode,
                'store_id' => $storeId,
                'user' => auth('admin')->check() ? auth('admin')->user()->email : null,
            ]);
            return response()->json([], 500);
        }

        EventLogger::success('backup.completed', [
            'trigger' => 'web',
            'store_id' => $storeId,
            'filename' => 'unknown (Artisan exit 0)',
        ]);
        return response()->json(['message' => 'Backup selesai.']);
    })->name('admin.backups.now');
    Route::get('/backups/download/{filename}', [App\Http\Controllers\Admin\BackupController::class, 'download'])->name('admin.backups.download');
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
