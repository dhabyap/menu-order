<?php

namespace App\Providers;

use App\Console\Commands\PurgeOldLogs;
use App\Support\CurrentStore;
use App\Support\StoreBrand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentStore::class);
    }

    public function boot(): void
    {
        View::composer('admin', function ($view): void {
            $view->with(app(StoreBrand::class)->current());
        });
    }
}
