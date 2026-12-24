<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CheckoutWhatsAppUrlTest extends TestCase
{
    use RefreshDatabase;

    private function seedStore(): void
    {
        DB::table('store_settings')->updateOrInsert(['store_id' => 1, 'key' => 'whatsapp'], ['value' => '6289674952567']);
        DB::table('store_settings')->updateOrInsert(['store_id' => 1, 'key' => 'store_name'], ['value' => 'Chagow']);

        DB::table('products')->insert([
            'store_id' => 1,
            'prototype_id' => 'proto-1',
            'name' => 'Teh Melati',
            'price' => 12000,
            'options' => json_encode([]),
            'available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Budi',
            'phone' => '081234567890',
            'address' => '',
            'service' => 'Ambil Sendiri',
            'note' => 'es dipisah',
            'client_token' => 'token-uji-1',
            'items' => [
                ['product_id' => 'proto-1', 'quantity' => 2, 'note' => null, 'options' => []],
            ],
        ], $overrides);
    }

    public function test_checkout_response_carries_whatsapp_url_and_tracking_url(): void
    {
        $this->seedStore();

        $response = $this->postJson('/api/orders', $this->payload())->assertCreated();

        $waUrl = $response->json('whatsapp_url');
        $trackingToken = $response->json('tracking_token');

        $this->assertNotNull($waUrl);
        $this->assertStringStartsWith('https://wa.me/6289674952567?text=', $waUrl);

        $decoded = urldecode($waUrl);
        $this->assertStringContainsString('PESANAN BARU - Chagow', $decoded);
        $this->assertStringContainsString('Teh Melati', $decoded);
        $this->assertStringContainsString('/track/'.$trackingToken, $decoded);

        $this->assertSame(url('/toko/track/'.$trackingToken), $response->json('tracking_url'));
    }

    public function test_duplicate_checkout_returns_the_same_whatsapp_url(): void
    {
        $this->seedStore();

        $first = $this->postJson('/api/orders', $this->payload())->assertCreated();
        $second = $this->postJson('/api/orders', $this->payload())->assertCreated();

        $this->assertSame($first->json('code'), $second->json('code'));
        $this->assertSame($first->json('whatsapp_url'), $second->json('whatsapp_url'));
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_whatsapp_url_is_null_when_store_number_is_missing(): void
    {
        $this->seedStore();
        DB::table('store_settings')->where('key', 'whatsapp')->update(['value' => '']);
        config()->set('store.whatsapp', '');

        // The order itself is refused when no number is configured.
        $this->postJson('/api/orders', $this->payload())
            ->assertStatus(422)
            ->assertJson(['message' => 'Pesanan belum disimpan karena nomor WhatsApp toko belum diatur. Silakan hubungi pengelola toko.']);
    }
}
