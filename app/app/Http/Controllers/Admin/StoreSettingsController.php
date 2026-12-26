<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSettingsRequest;
use App\Services\EventLogger;
use App\Services\PlanService;
use App\Services\ProductImageService;
use App\Support\CurrentStore;
use Illuminate\Support\Facades\Storage;

class StoreSettingsController extends Controller
{
    public function update(StoreSettingsRequest $request, ProductImageService $images, PlanService $plans)
    {
        $data = $request->validated();
        $store = CurrentStore::get();

        if (! empty($data['theme']) && ! $plans->canUseTheme($store, $data['theme'])) {
            return back()->withInput()->withErrors([
                'theme' => 'Tema '.$data['theme'].' tersedia di paket Pro dan Bisnis. Silakan upgrade di tab Paket & Tagihan.',
            ]);
        }

        $customDomain = $data['custom_domain'] ?? null;
        if ($customDomain !== null && $customDomain !== $store->custom_domain && ! $plans->can($store, 'custom_domain')) {
            return back()->withInput()->withErrors([
                'custom_domain' => 'Custom domain tersedia di paket Bisnis. Silakan upgrade di tab Paket & Tagihan.',
            ]);
        }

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

        $oldLogo = CurrentStore::setting('logo_path');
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
            'theme' => $data['theme'] ?? null,
            'brand_color' => $data['brand_color'] ?? null,
            'accent_color' => $data['accent_color'] ?? null,
        ] as $key => $value) {
            CurrentStore::putSetting($key, $value);
        }

        $storeUpdates = ['name' => $data['store_name']];
        if (array_key_exists('custom_domain', $data) && ($plans->can($store, 'custom_domain') || $data['custom_domain'] === null)) {
            $storeUpdates['custom_domain'] = $data['custom_domain'];
        }
        CurrentStore::get()->update($storeUpdates);

        if ($newLogo) {
            CurrentStore::putSetting('logo_path', $newLogo);
        } elseif ($request->boolean('remove_logo')) {
            CurrentStore::table('store_settings')->where('key', 'logo_path')->delete();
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
                'theme',
                'brand_color',
                'accent_color',
                'logo_path',
            ])),
            'store_name' => $data['store_name'],
        ]);

        return back()->with('success', 'Pengaturan toko tersimpan.');
    }
}
