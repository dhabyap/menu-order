<?php

namespace App\Support;

use App\Models\Store;
use Illuminate\Support\Facades\Storage;

/**
 * Store name, tagline and logo for the store the current request belongs to.
 */
class StoreBrand
{
    public function current(): array
    {
        $storeId = StoreContext::current();
        $settings = StoreSettings::forStore($storeId);
        $path = $settings['logo_path'] ?? null;

        // A freshly created store may have no settings rows yet; its name and
        // tagline live on the stores table until the owner fills the settings.
        $store = StoreContext::model() ?? Store::find($storeId);

        return [
            'storeName' => $settings['store_name'] ?? $store?->name ?? 'Toko',
            'storeTagline' => $settings['store_tagline'] ?? '',
            'logoUrl' => $path && Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : null,
        ];
    }
}
