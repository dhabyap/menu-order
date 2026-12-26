<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PasswordResetController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\RegisterController;
use App\Http\Controllers\Admin\StoreSettingsController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Api\OrderLookupController;
use App\Http\Controllers\CheckoutSuccessController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Platform\StoreController as PlatformStoreController;
use App\Http\Controllers\Platform\SystemController;
use App\Models\Store;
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

Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::post('/daftar', [LandingController::class, 'apply'])->middleware('throttle:5,1')->name('landing.apply');
Route::get('/register', [RegisterController::class, 'showForm'])->name('register');
Route::post('/register', [RegisterController::class, 'register'])->middleware('throttle:5,1')->name('register.post');
Route::get('/harga', [LandingController::class, 'pricing'])->name('pages.pricing');
Route::get('/bantuan', [LandingController::class, 'faq'])->name('pages.faq');
Route::get('/syarat-ketentuan', [LandingController::class, 'terms'])->name('pages.terms');
Route::get('/kebijakan-privasi', [LandingController::class, 'privacy'])->name('pages.privacy');

// Addresses from before multi-store. Tracking links already sent over WhatsApp
// must keep working, so they are forwarded to the store that owns the order.
Route::get('/track', fn (Request $request) => LegacyStoreRedirect::to($request, '/track'));
Route::get('/track/{token}', fn (Request $request, string $token) => LegacyStoreRedirect::toOrder($request, '/track/', $token))
    ->middleware('throttle:30,1');
Route::get('/checkout/success/{token}', fn (Request $request, string $token) => LegacyStoreRedirect::toOrder($request, '/checkout/success/', $token))
    ->middleware('throttle:30,1');

Route::get('/admin/login', [AuthController::class, 'showLoginForm'])->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('admin.login.post');
Route::post('/admin/logout', [AuthController::class, 'logout'])->name('admin.logout');

Route::get('/admin/forgot-password', [PasswordResetController::class, 'showForgotForm'])->name('admin.password.request');
Route::post('/admin/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('admin.password.email');
Route::get('/admin/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('admin.password.reset');
Route::post('/admin/reset-password', [PasswordResetController::class, 'resetPassword'])->middleware('throttle:5,1')->name('admin.password.update');

Route::get('/admin/verify-email/{id}/{hash}', [RegisterController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('admin.verification.verify');
Route::post('/admin/email/verification-notification', [RegisterController::class, 'resendVerification'])
    ->middleware(['auth:admin', 'throttle:6,1'])
    ->name('admin.verification.send');

Route::put('/admin/account', [AccountController::class, 'update'])->middleware(['auth:admin', 'throttle:10,1'])->name('admin.account.update');

Route::middleware(['auth:admin', 'platform.admin'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/', [PlatformStoreController::class, 'index'])->name('index');
    Route::post('/stores', [PlatformStoreController::class, 'store'])->name('stores.store');
    Route::get('/stores/{store:id}', [PlatformStoreController::class, 'show'])->whereNumber('store')->name('stores.show');
    Route::put('/stores/{store:id}', [PlatformStoreController::class, 'update'])->whereNumber('store')->name('stores.update');
    Route::post('/stores/{store:id}/open', [PlatformStoreController::class, 'open'])->whereNumber('store')->name('stores.open');
    Route::post('/stores/{store:id}/admins', [PlatformStoreController::class, 'addAdmin'])->whereNumber('store')->name('admins.store');
    Route::post('/stores/{store:id}/admins/{admin}/password', [PlatformStoreController::class, 'resetPassword'])->whereNumber(['store', 'admin'])->name('admins.password');
    Route::delete('/stores/{store:id}/admins/{admin}', [PlatformStoreController::class, 'removeAdmin'])->whereNumber(['store', 'admin'])->name('admins.destroy');
    Route::post('/applications/{application}/dismiss', [PlatformStoreController::class, 'dismissApplication'])->whereNumber('application')->name('applications.dismiss');
    Route::get('/system', [SystemController::class, 'index'])->name('system');
    Route::post('/system/backups', [SystemController::class, 'backup'])->middleware('throttle:6,1')->name('backups.store');
    Route::get('/system/backups/{filename}', [SystemController::class, 'download'])->where('filename', '[A-Za-z0-9_\-]+\.sql')->name('backups.download');
});

Route::middleware(['auth:admin', 'admin.store', 'log.activity'])->prefix('admin')->group(function () {
    Route::get('/', [DashboardController::class, 'index']);
    Route::get('/overview', [DashboardController::class, 'overview'])->name('admin.overview');
    Route::get('/orders', [OrderController::class, 'index'])->name('admin.orders.index');
    Route::get('/orders/table', [OrderController::class, 'table'])->name('admin.orders.table');
    Route::get('/orders/{id}', [OrderController::class, 'show'])->whereNumber('id')->name('admin.orders.show');
    Route::patch('/orders/{id}/status', [OrderController::class, 'update'])->whereNumber('id')->name('admin.orders.update');
    Route::patch('/products/{id}', [ProductController::class, 'toggle'])->whereNumber('id')->name('admin.products.toggle');
    Route::get('/activity-log', [App\Http\Controllers\Admin\ActivityLogController::class, 'index'])->name('admin.activity-log');
    Route::get('/system-log', [App\Http\Controllers\Admin\ActivityLogController::class, 'systemLog'])->name('admin.system-log');

    Route::middleware('store.owner')->group(function () {
        Route::post('/settings', [StoreSettingsController::class, 'update'])->name('admin.settings.update');
        Route::get('/orders/export', [OrderController::class, 'export'])->name('admin.orders.export');

        Route::post('/products', [ProductController::class, 'store'])->name('admin.products.create');
        Route::put('/products/{id}', [ProductController::class, 'update'])->whereNumber('id')->name('admin.products.update');
        Route::delete('/products/{id}', [ProductController::class, 'destroy'])->whereNumber('id')->name('admin.products.delete');
        Route::patch('/products/reorder', [ProductController::class, 'reorder'])->name('admin.products.reorder');

        Route::get('/categories', [CategoryController::class, 'index'])->name('admin.categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('admin.categories.store');
        Route::put('/categories/{id}', [CategoryController::class, 'update'])->whereNumber('id')->name('admin.categories.update');
        Route::delete('/categories/{id}', [CategoryController::class, 'destroy'])->whereNumber('id')->name('admin.categories.destroy');
        Route::post('/categories/merge', [CategoryController::class, 'merge'])->name('admin.categories.merge');
        Route::patch('/categories/reorder', [CategoryController::class, 'reorder'])->name('admin.categories.reorder');

        Route::post('/billing/checkout', [BillingController::class, 'checkout'])->name('admin.billing.checkout');
        Route::post('/billing/invoices/{invoice}/confirm-demo', [BillingController::class, 'confirmDemo'])
            ->whereNumber('invoice')
            ->name('admin.billing.confirm-demo');

        Route::post('/team', [TeamController::class, 'store'])->name('admin.team.store');
        Route::delete('/team/{id}', [TeamController::class, 'destroy'])->whereNumber('id')->name('admin.team.destroy');
    });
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
