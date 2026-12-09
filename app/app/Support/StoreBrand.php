<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Store name, tagline and logo for the store the current request belongs to.
 */
class StoreBrand
{
    public function current(): array
    {
        $settings = StoreSettings::forStore(StoreContext::current());
        $path = $settings['logo_path'] ?? null;

        return [
            'storeName' => $settings['store_name'] ?? 'Toko',
            'storeTagline' => $settings['store_tagline'] ?? '',
            'logoUrl' => $path && Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : null,
        ];
    }
}
