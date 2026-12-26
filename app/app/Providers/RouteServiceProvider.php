<?php

namespace App\Providers;

use App\Http\Controllers\Api\BillingWebhookController;
use App\Models\Store;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        $this->routes(function () {
            Route::middleware(['api', 'store'])
                ->prefix('{store}/api')
                ->where(['store' => Store::SLUG_PATTERN])
                ->group(base_path('routes/api.php'));

            // Without a store in the address: the default store.
            Route::middleware(['api', 'store'])
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('api')
                ->post('/api/billing/webhook', BillingWebhookController::class)
                ->name('api.billing.webhook');

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
