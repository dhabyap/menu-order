<?php

namespace Tests\Feature;

use App\Support\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PublicOrderTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function seedOrder(array $overrides = []): string
    {
        $trackingTokenPlain = Str::random(64);
        $trackingTokenHash = hash('sha256', $trackingTokenPlain);

        DB::table('orders')->insert(array_merge([
            'store_id' => 1,
            'code' => 'RT-261028-ABC12',
            'customer_name' => 'Budi',
            'phone' => '081234567890',
            'address' => 'Jl. Karang Layung Dalam No. 11',
            'service' => 'Antar',
            'note' => 'Tolong dibungkus rapi',
            'subtotal' => 15000,
            'service_fee' => 5000,
            'total' => 20000,
            'status' => 'processing',
            'items' => json_encode([
                ['name' => 'Teh Melati', 'quantity' => 2, 'unit_price' => 5000, 'subtotal' => 10000, 'options' => ['Ukuran' => 'Large']],
                ['name' => 'Teh Lemon', 'quantity' => 1, 'unit_price' => 5000, 'subtotal' => 5000, 'options' => ['Gula' => 'Pekat']],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
            'tracking_token_hash' => $trackingTokenHash,
            'tracking_token_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString($trackingTokenPlain),
            'otp_code' => null,
            'otp_expires_at' => null,
            'otp_attempts' => 0,
        ], $overrides));

        return $trackingTokenPlain;
    }

    public function test_tracking_page_shows_items_and_timeline_but_not_pii(): void
    {
        $token = $this->seedOrder([
            'address' => 'Jl. Karang Layung Dalam No. 11',
            'note' => 'Tolong dibungkus rapi',
        ]);

        $this->get('/toko/track/'.$token)
            ->assertOk()
            // PII should NOT be displayed
            ->assertDontSee('Jl. Karang Layung Dalam No. 11')
            ->assertDontSee('Tolong dibungkus rapi')
            ->assertDontSee('081234567890')
            ->assertDontSee('Budi')
            // But should show masked name
            ->assertSee('B***')
            // Items and timeline should be visible
            ->assertSee('Ukuran: Large')
            ->assertSee('track-timeline', false)
            ->assertSee('Pesanan sedang disiapkan.')
            ->assertSee('Teh Melati')
            ->assertSee('Teh Lemon');
    }

    public function test_tracking_form_is_available_without_a_token(): void
    {
        $this->get('/toko/track')
            ->assertOk()
            ->assertSee('Lacak Pesanan')
            ->assertSee('Tautan lacak ada di pesan WhatsApp');
    }

    public function test_known_token_returns_order_details_view(): void
    {
        $token = $this->seedOrder();

        $response = $this->get('/toko/track/'.$token);

        $response->assertOk()
            ->assertSee('RT-261028-ABC12')
            // Name should be masked
            ->assertSee('B***')
            ->assertDontSee('Budi')
            ->assertSee('Antar')
            ->assertSee('Rp 20.000')
            ->assertSee(OrderStatus::label('processing'))
            // Items should be visible
            ->assertSee('Teh Melati')
            ->assertSee('Teh Lemon')
            ->assertSee('Ukuran: Large');
    }

    public function test_unknown_token_returns_friendly_not_found_view(): void
    {
        $this->seedOrder();

        $this->get('/toko/track/'.Str::random(64))
            ->assertOk()
            ->assertSee('Kode Tidak Ditemukan');
    }

    public function test_tracking_page_does_not_require_login(): void
    {
        $token = $this->seedOrder();

        $this->get('/toko/track/'.$token)
            ->assertOk()
            ->assertSee('RT-261028-ABC12');
    }

    public function test_form_opens_the_order_from_a_token_or_a_pasted_link(): void
    {
        $token = $this->seedOrder();
        $target = url('/toko/track/'.$token);

        foreach ([$token, " {$token} ", $target, $target.'?utm_source=wa', "Lacak pesanan: {$target}"] as $input) {
            $this->get('/toko/track?'.http_build_query(['token' => $input]))->assertRedirect($target);
        }

        $this->get('/toko/track?token=')->assertOk()->assertSee('Lacak Pesanan');
        $this->get('/toko/track?token=a%2Fb')->assertOk()->assertSee('Kode Tidak Ditemukan');
    }

    public function test_open_order_hides_the_form_and_normalizes_the_store_number(): void
    {
        DB::table('store_settings')->updateOrInsert(['store_id' => 1, 'key' => 'whatsapp'], ['value' => '0812-3456-7890']);

        $this->get('/toko/track/'.$this->seedOrder(['status' => 'cancelled']))
            ->assertOk()
            ->assertSee('Pesanan dibatalkan')
            ->assertSee('wa.me/6281234567890')
            ->assertDontSee('name="token"', false)
            ->assertDontSee('track-timeline', false);
    }
}
