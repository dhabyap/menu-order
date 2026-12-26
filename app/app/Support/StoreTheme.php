<?php

namespace App\Support;

/**
 * Turns a store's two brand colours into the CSS variables used by every
 * customer page, so a new store only needs settings, not its own stylesheet.
 */
class StoreTheme
{
    public const DEFAULT_BRAND = '#17603c';

    public const DEFAULT_ACCENT = '#f7ab2f';

    /** Layout themes a store can choose from. */
    public const THEMES = [
        'minimal' => 'Minimal: bersih dan modern untuk segala toko',
        'ceria' => 'Ceria: ramai dan ceria, huruf besar',
        'butik' => 'Butik: tenang dan elegan',
        'malam' => 'Malam: gelap, foto jadi pusat',
    ];

    /** Ready-to-use industry presets applied on registration or in settings. */
    public const PRESETS = [
        'umum' => [
            'label' => 'Toko Umum / Retail',
            'description' => 'Bersih & universal untuk berbagai produk dan jasa.',
            'theme' => 'minimal',
            'brand_color' => '#1f3fbf',
            'accent_color' => '#e8eeff',
            'hero_heading' => 'Temukan produk pilihanmu.',
            'hero_description' => 'Jelajahi katalog lengkap kami, pilih varian yang sesuai, dan kirim pesanan langsung lewat WhatsApp.',
        ],
        'fnb' => [
            'label' => 'F&B / Kuliner / Jajanan',
            'description' => 'Cerita warna cerah & ramah untuk makanan atau minuman.',
            'theme' => 'ceria',
            'brand_color' => '#17603c',
            'accent_color' => '#f7ab2f',
            'hero_heading' => 'Pilih menu favoritmu.',
            'hero_description' => 'Telusuri menu yang tersedia, atur varian rasa atau ukuran, lalu kirim pesanan ke WhatsApp kami.',
        ],
        'cafe' => [
            'label' => 'Kafe & Bakery',
            'description' => 'Editorial tenang dengan tipografi hangat untuk kopi & pastry.',
            'theme' => 'butik',
            'brand_color' => '#3b1b14',
            'accent_color' => '#ead9c7',
            'hero_heading' => 'Disajikan hangat setiap hari.',
            'hero_description' => 'Pilih minuman dan sajian favoritmu, lalu ambil di tempat atau antar ke alamatmu.',
        ],
        'kedai' => [
            'label' => 'Kedai Malam / Street Food',
            'description' => 'Latar gelap kontras tinggi agar foto produk makin menonjol.',
            'theme' => 'malam',
            'brand_color' => '#4a154b',
            'accent_color' => '#f7ab2f',
            'hero_heading' => 'Pesan cepat tanpa antre.',
            'hero_description' => 'Cek menu yang tersedia malam ini, pilih porsi atau topping, dan kirim pesanan via WhatsApp.',
        ],
        'butik_fashion' => [
            'label' => 'Butik / Fashion / Craft',
            'description' => 'Minimalis elegan untuk produk lifestyle, fashion, atau kerajinan.',
            'theme' => 'butik',
            'brand_color' => '#1e293b',
            'accent_color' => '#e2d9c8',
            'hero_heading' => 'Koleksi pilihan untukmu.',
            'hero_description' => 'Lihat detail produk, pilih ukuran atau warna yang tersedia, lalu lanjutkan pemesanan lewat WhatsApp.',
        ],
    ];

    public const DEFAULT_THEME = 'ceria';

    /** @return array<string, string> */
    public static function preset(?string $key): array
    {
        if (is_string($key) && array_key_exists($key, self::PRESETS)) {
            return self::PRESETS[$key];
        }

        return self::PRESETS['umum'];
    }

    private const INK = '#231815';

    /**
     * Resolve the layout theme. A valid preview name wins over the saved one,
     * which lets an owner look at a theme before saving it.
     */
    public static function name(?string $saved, mixed $preview = null): string
    {
        foreach ([$preview, $saved] as $candidate) {
            if (is_string($candidate) && array_key_exists($candidate, self::THEMES)) {
                return $candidate;
            }
        }

        return self::DEFAULT_THEME;
    }

    public static function cssVariables(): string
    {
        $settings = CurrentStore::check() ? CurrentStore::settings() : [];

        $brand = self::readableOnWhite(self::hex($settings['brand_color'] ?? null, self::DEFAULT_BRAND));
        $accent = self::hex($settings['accent_color'] ?? null, self::DEFAULT_ACCENT);
        $onAccent = self::contrast($accent, self::INK) >= self::contrast($accent, '#ffffff') ? self::INK : '#ffffff';

        return "--brand:{$brand};--accent:{$accent};--on-accent:{$onAccent}";
    }

    /**
     * Only a strict hex value may reach the inline style.
     */
    private static function hex(mixed $value, string $default): string
    {
        return is_string($value) && preg_match('/^#[0-9a-f]{6}$/iD', $value) ? strtolower($value) : $default;
    }

    /**
     * Buttons carry white text, so darken a pale brand colour until it passes AA.
     */
    private static function readableOnWhite(string $hex): string
    {
        while (self::contrast($hex, '#ffffff') < 4.5) {
            $hex = vsprintf('#%02x%02x%02x', array_map(fn ($c) => (int) floor($c * 0.92), self::rgb($hex)));
        }

        return $hex;
    }

    private static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function ($c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * @return array{int, int, int}
     */
    private static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(substr($hex, 1), 2));
    }
}
