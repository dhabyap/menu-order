<?php

namespace App\Providers;

use App\Console\Commands\PurgeOldLogs;
use App\Models\Store;
use App\Support\ActiveStore;
use App\Support\StoreBrand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        View::composer(['admin', 'login'], function ($view): void {
            $view->with(app(StoreBrand::class)->current());
            $view->with($this->storeSwitcherData());
        });
    }

    /**
     * Data for the store switcher shown in the dashboard header.
     *
     * @return array<string, mixed>
     */
    private function storeSwitcherData(): array
    {
        if (! Schema::hasTable('stores')) {
            return ['activeStore' => null, 'accessibleStores' => collect()];
        }

        $activeStore = app(ActiveStore::class);
        $accessibleIds = $activeStore->accessibleIds();

        $stores = $accessibleIds === []
            ? collect()
            : Store::query()->whereIn('id', $accessibleIds)->orderBy('name')->get();

        return [
            'activeStore' => $stores->firstWhere('id', $activeStore->id()),
            'accessibleStores' => $stores,
        ];
    }
}
