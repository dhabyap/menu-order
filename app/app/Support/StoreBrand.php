<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class StoreBrand
{
    public function __construct(private readonly ActiveStore $activeStore) {}

    public function current(): array
    {
        $settings = $this->settings();
        $path = $settings['logo_path'] ?? null;

        return [
            'storeName' => $settings['store_name'] ?? 'Toko',
            'storeTagline' => $settings['store_tagline'] ?? '',
            'logoUrl' => $path && Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : null,
        ];
    }

    /**
     * Settings rows belonging to the active store only.
     *
     * @return array<string, string|null>
     */
    private function settings(): array
    {
        if (! Schema::hasTable('store_settings')) {
            return [];
        }

        $query = DB::table('store_settings');

        if (Schema::hasColumn('store_settings', 'store_id')) {
            $query->where('store_id', $this->activeStore->id());
        }

        return $query->pluck('value', 'key')->all();
    }
}
