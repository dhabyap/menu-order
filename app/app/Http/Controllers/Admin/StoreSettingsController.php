<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSettingsRequest;
use App\Services\EventLogger;
use App\Services\ProductImageService;
use App\Support\ActiveStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class StoreSettingsController extends Controller
{
    public function __construct(private readonly ActiveStore $activeStore) {}

    public function update(StoreSettingsRequest $request, ProductImageService $images)
    {
        $data = $request->validated();
        $storeId = $this->activeStore->id();

        // Auto-generate Google Maps embed URL when coordinates are supplied but the URL is empty.
        $lat = $data['store_latitude'] ?? null;
        $lng = $data['store_longitude'] ?? null;
        $url = $data['store_maps_url'] ?? '';
        if (is_numeric($lat) && is_numeric($lng) && trim($url) === '') {
            $data['store_maps_url'] = sprintf(
                'https://www.google.com/maps/search/?api=1&query=%s,%s',
                $lat,
                $lng,
            );
        }

        $oldLogo = DB::table('store_settings')->where('store_id', $storeId)->where('key', 'logo_path')->value('value');
        $newLogo = null;

        if ($request->hasFile('logo')) {
            $newLogo = $images->store($request->file('logo'));
        }

        foreach ([
            'whatsapp' => $data['whatsapp'] ?? '',
            'delivery_fee' => (string) $data['delivery_fee'],
            'delivery_fee_per_km' => (string) ($data['delivery_fee_per_km'] ?? 0),
            'delivery_included_km' => (string) ($data['delivery_included_km'] ?? 0),
            'delivery_rounding_km' => (string) ($data['delivery_rounding_km'] ?? 0.5),
            'delivery_max_km' => (string) ($data['delivery_max_km'] ?? 0),
            'store_address' => $data['store_address'] ?? '',
            'store_maps_url' => $data['store_maps_url'] ?? '',
            'store_latitude' => $data['store_latitude'] ?? null,
            'store_longitude' => $data['store_longitude'] ?? null,
            'store_name' => $data['store_name'],
            'store_tagline' => $data['store_tagline'] ?? '',
            'hero_heading' => $data['hero_heading'],
            'hero_description' => $data['hero_description'],
            'marketing_badges' => $data['marketing_badges'] ?? '',
            'open_time' => $data['open_time'] ?? null,
            'close_time' => $data['close_time'] ?? null,
        ] as $key => $value) {
            DB::table('store_settings')->updateOrInsert(['store_id' => $storeId, 'key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        }

        if ($newLogo) {
            DB::table('store_settings')->updateOrInsert(['store_id' => $storeId, 'key' => 'logo_path'], ['value' => $newLogo, 'updated_at' => now(), 'created_at' => now()]);
        } elseif ($request->boolean('remove_logo')) {
            DB::table('store_settings')->where('store_id', $storeId)->where('key', 'logo_path')->delete();
        }

        if (($newLogo || $request->boolean('remove_logo')) && $oldLogo) {
            Storage::disk('public')->delete($oldLogo);
        }

        EventLogger::success('settings.updated', [
            'changed_keys' => array_values(array_filter([
                'whatsapp',
                'delivery_fee',
                'delivery_fee_per_km',
                'delivery_included_km',
                'delivery_rounding_km',
                'delivery_max_km',
                'store_address',
                'store_maps_url',
                'store_latitude',
                'store_longitude',
                'store_name',
                'store_tagline',
                'hero_heading',
                'hero_description',
                'marketing_badges',
                'open_time',
                'close_time',
                'logo_path',
            ])),
            'store_name' => $data['store_name'],
            'store_id' => $storeId,
        ]);

        // Keep the stores table name in sync with the friendly store name.
        \App\Models\Store::query()->whereKey($storeId)->update(['name' => $data['store_name']]);

        return back()->with('success', 'Pengaturan toko tersimpan.');
    }
}
