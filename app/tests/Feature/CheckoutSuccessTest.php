<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutSuccessTest extends TestCase
{
    use RefreshDatabase;

    private function seedOrder(array $overrides = []): string
    {
        $token = Str::random(64);

        DB::table('orders')->insert(array_merge([
            'store_id' => 1,
            'code' => 'RT-261209-ABC12',
            'customer_name' => 'Budi',
            'phone' => '081234567890',
            'address' => 'Jl. Karang Layung Dalam No. 11',
            'service' => 'Antar',
            'note' => 'Tolong dibungkus rapi',
            'subtotal' => 15000,
            'service_fee' => 5000,
            'total' => 20000,
            'status' => 'pending',
            'items' => json_encode([
                ['name' => 'Teh Melati', 'quantity' => 2, 'unit_price' => 5000, 'subtotal' => 10000, 'options' => ['Ukuran' => 'Large']],
                ['name' => 'Teh Lemon', 'quantity' => 1, 'unit_price' => 5000, 'subtotal' => 5000, 'options' => ['Gula' => 'Pekat']],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
            'tracking_token_hash' => hash('sha256', $token),
            'tracking_token_encrypted' => Crypt::encryptString($token),
        ], $overrides));

        return $token;
    }

    private function seedSettings(array $overrides = []): void
    {
        foreach (array_merge([
            'store_name' => 'Chagow',
            'whatsapp' => '6289674952567',
        ], $overrides) as $key => $value) {
            DB::table('store_settings')->updateOrInsert(['store_id' => 1, 'key' => $key], ['value' => $value]);
        }
    }

    public function test_success_page_renders_order_and_whatsapp_link(): void
    {
        $this->seedSettings();
        $token = $this->seedOrder();

        $response = $this->get('/toko/checkout/success/'.$token);

        $response->assertOk()
            ->assertSee('RT-261209-ABC12')
            ->assertSee('Teh Melati')
            ->assertSee('wa.me/6289674952567')
            ->assertSee('/track/'.$token, false);
    }

    public function test_success_page_is_not_reachable_by_order_code(): void
    {
        $this->seedSettings();
        $this->seedOrder();

        $this->get('/toko/checkout/success/RT-261209-ABC12')->assertNotFound();
    }

    public function test_unknown_token_returns_not_found(): void
    {
        $this->seedSettings();

        $this->get('/toko/checkout/success/'.Str::random(64))->assertNotFound();
    }

    public function test_local_whatsapp_number_is_normalized_to_international(): void
    {
        $this->seedSettings(['whatsapp' => '0812-3456-7890']);
        $token = $this->seedOrder();

        $this->get('/toko/checkout/success/'.$token)
            ->assertOk()
            ->assertSee('wa.me/6281234567890');
    }

    public function test_missing_whatsapp_number_still_renders_the_order(): void
    {
        $this->seedSettings(['whatsapp' => '']);
        $token = $this->seedOrder();

        $this->get('/toko/checkout/success/'.$token)
            ->assertOk()
            ->assertSee('RT-261209-ABC12')
            ->assertDontSee('wa.me/');
    }
}
