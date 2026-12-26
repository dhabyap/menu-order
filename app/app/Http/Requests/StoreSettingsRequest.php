<?php

namespace App\Http\Requests;

use App\Support\CurrentStore;
use App\Support\StoreTheme;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class StoreSettingsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'whatsapp' => ['nullable', 'regex:/^62[1-9][0-9]{7,12}$/'],
            'delivery_fee' => ['required', 'integer', 'min:0', 'max:10000000'],
            'delivery_fee_per_km' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'delivery_included_km' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'delivery_rounding_km' => ['nullable', 'numeric', 'gt:0', 'max:10'],
            'delivery_max_km' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'store_address' => ['nullable', 'string', 'max:500'],
            'store_maps_url' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, callable $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    // Allow if it matches either allowed domain; reject anything else.
                    if (! preg_match('/^https:\/\/(?:www\.)?(google\.com\/maps|openstreetmap\.org)/i', $value)) {
                        $fail('URL peta harus dari google.com/maps atau openstreetmap.org dan menggunakan HTTPS.');
                    }
                },
            ],
            'store_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'store_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'store_name' => ['required', 'string', 'max:120'],
            'store_tagline' => ['nullable', 'string', 'max:120'],
            'hero_heading' => ['required', 'string', 'max:160'],
            'hero_description' => ['required', 'string', 'max:500'],
            'marketing_badges' => ['nullable', 'string', 'max:1000'],
            'theme' => ['nullable', Rule::in(array_keys(StoreTheme::THEMES))],
            'brand_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'accent_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'open_time' => ['nullable', 'date_format:H:i'],
            'close_time' => ['nullable', 'date_format:H:i'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', function (string $attribute, UploadedFile $value, callable $fail): void {
                $size = @getimagesize($value->getRealPath());
                if (! $size) {
                    $fail('Gambar tidak valid. Pastikan file gambar yang dipilih benar.');
                } elseif ($size[0] > 4000 || $size[1] > 4000) {
                    $fail('Dimensi logo terlalu besar. Maksimal 4000 × 4000 piksel.');
                }
            }],
            'remove_logo' => ['nullable', 'boolean'],
            'custom_domain' => [
                'nullable',
                'string',
                'max:120',
                'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i',
                Rule::unique('stores', 'custom_domain')->ignore(CurrentStore::id()),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $normalizeTime = static function ($value): ?string {
            if (! is_string($value)) {
                return null;
            }

            $value = trim($value);
            if ($value === '') {
                return null;
            }

            // Some clients submit HTML time values with seconds (HH:mm:ss).
            if (preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/', $value)) {
                return substr($value, 0, 5);
            }

            return $value;
        };

        $rawDomain = $this->input('custom_domain');
        $cleanDomain = is_string($rawDomain) ? strtolower(trim($rawDomain)) : null;
        if ($cleanDomain !== null) {
            $cleanDomain = preg_replace('#^https?://#', '', $cleanDomain);
            $cleanDomain = rtrim((string) $cleanDomain, '/');
            if ($cleanDomain === '') {
                $cleanDomain = null;
            }
        }

        $this->merge([
            'open_time' => $normalizeTime($this->input('open_time')),
            'close_time' => $normalizeTime($this->input('close_time')),
            'custom_domain' => $cleanDomain,
        ]);
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                // Allow $open > $close: overnight hours are valid (e.g. 20:00 → 02:00).
                // StoreHours already handles this via the $open < $close branch.
                // The only case that blocks all day is when both are equal, but that is
                // also handled by StoreHours::isClosedAllDay() so no extra rejection is needed.
            },
        ];
    }
}
