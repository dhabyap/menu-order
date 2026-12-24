<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderLookupTest extends TestCase
{
    use RefreshDatabase;

    private function seedOrder(array $overrides = []): int
    {
        return DB::table('orders')->insertGetId(array_merge([
            'store_id' => 1,
            'code' => 'RT-261022-A1IZW',
            'customer_name' => 'Pelanggan',
            'phone' => '081234567890',
            'address' => 'Jl. Mawar No. 5',
            'service' => 'Ambil Sendiri',
            'note' => 'Pakai gula aren',
            'subtotal' => 7000,
            'service_fee' => 0,
            'total' => 7000,
            'status' => 'pending',
            'items' => json_encode([[
                'product_id' => 'teh-melati',
                'name' => 'Teh Melati',
                'options' => ['Ukuran' => 'Large'],
                'unit_price' => 7000,
                'quantity' => 2,
                'subtotal' => 14000,
            ]]),
            'created_at' => now(),
            'updated_at' => now(),
            'tracking_token_hash' => null,
            'tracking_token_encrypted' => null,
            'otp_code' => null,
            'otp_expires_at' => null,
            'otp_attempts' => 0,
        ], $overrides));
    }

    private function requestOtp(string $phone): array
    {
        $response = $this->postJson('/api/orders/lookup/otp', ['phone' => $phone]);
        $response->assertOk();
        $data = $response->json();

        // In testing environment, OTP code is returned in response
        return ['response' => $response, 'otp_code' => $data['otp_code'] ?? null];
    }

    private function lookupWithOtp(string $phone, string $otpCode): array
    {
        $response = $this->postJson('/api/orders/lookup', [
            'phone' => $phone,
            'otp_code' => $otpCode,
        ]);

        return ['response' => $response, 'data' => $response->json()];
    }

    public function test_known_phone_returns_orders_with_code_and_status_label(): void
    {
        $this->seedOrder();

        // Step 1: Request OTP
        $otpResult = $this->requestOtp('081234567890');
        $otpCode = $otpResult['otp_code'];
        $this->assertNotNull($otpCode, 'OTP code should be returned in testing environment');

        // Step 2: Lookup with OTP
        $lookupResult = $this->lookupWithOtp('081234567890', $otpCode);
        $response = $lookupResult['response'];

        $response->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.code', 'RT-261022-A1IZW')
            ->assertJsonPath('orders.0.status', 'pending')
            ->assertJsonPath('orders.0.status_label', 'Menunggu')
            // Items are no longer returned in the phone lookup response
            ->assertJsonMissingPath('orders.0.items');
    }

    public function test_phone_in_62_format_finds_order_stored_in_08_format(): void
    {
        $this->seedOrder(['phone' => '081234567890']);

        $otpResult = $this->requestOtp('081234567890');
        $otpCode = $otpResult['otp_code'];

        $lookupResult = $this->lookupWithOtp('6281234567890', $otpCode);
        $response = $lookupResult['response'];

        $response->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.code', 'RT-261022-A1IZW');
    }

    public function test_order_stored_in_62_format_is_found_by_08_phone(): void
    {
        $this->seedOrder(['phone' => '6281234567890']);

        $otpResult = $this->requestOtp('6281234567890');
        $otpCode = $otpResult['otp_code'];

        $lookupResult = $this->lookupWithOtp('081234567890', $otpCode);
        $response = $lookupResult['response'];

        $response->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.code', 'RT-261022-A1IZW');
    }

    public function test_unknown_phone_returns_empty_list(): void
    {
        $this->seedOrder();

        $otpResult = $this->requestOtp('089999999999');
        $otpCode = $otpResult['otp_code'];

        $lookupResult = $this->lookupWithOtp('089999999999', $otpCode);
        $response = $lookupResult['response'];

        $response->assertOk()
            ->assertJsonCount(0, 'orders');
    }

    public function test_invalid_phone_is_rejected(): void
    {
        $this->postJson('/api/orders/lookup', ['phone' => '12345', 'otp_code' => '123456'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    public function test_missing_phone_is_rejected(): void
    {
        $this->postJson('/api/orders/lookup', ['otp_code' => '123456'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    public function test_missing_otp_is_rejected(): void
    {
        $this->postJson('/api/orders/lookup', ['phone' => '081234567890'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('otp_code');
    }

    public function test_invalid_otp_is_rejected(): void
    {
        $this->seedOrder();

        $otpResult = $this->requestOtp('081234567890');
        // Use wrong OTP
        $lookupResult = $this->lookupWithOtp('081234567890', '000000');
        $response = $lookupResult['response'];

        $response->assertStatus(422)
            ->assertJson(['message' => 'Kode OTP salah atau sudah kedaluwarsa']);
    }

    public function test_response_does_not_leak_private_fields(): void
    {
        $this->seedOrder([
            'customer_name' => 'Rahasia Missions',
            'address' => 'Jl. Rahasia No. 9',
            'note' => 'Catatan rahasia',
        ]);

        $otpResult = $this->requestOtp('081234567890');
        $otpCode = $otpResult['otp_code'];

        $lookupResult = $this->lookupWithOtp('081234567890', $otpCode);
        $response = $lookupResult['response'];

        $response->assertOk()
            ->assertJsonMissing(['address' => 'Jl. Rahasia No. 9'])
            ->assertJsonMissing(['customer_name' => 'Rahasia Missions'])
            ->assertJsonMissing(['note' => 'Catatan rahasia'])
            ->assertJsonMissingPath('orders.0.address')
            ->assertJsonMissingPath('orders.0.customer_name')
            ->assertJsonMissingPath('orders.0.note')
            ->assertJsonMissingPath('orders.0.phone');
    }

    public function test_guest_can_use_lookup_endpoint(): void
    {
        $this->seedOrder();

        $otpResult = $this->requestOtp('081234567890');
        $otpCode = $otpResult['otp_code'];

        $lookupResult = $this->lookupWithOtp('081234567890', $otpCode);
        $response = $lookupResult['response'];

        $response->assertOk()
            ->assertJsonCount(1, 'orders');
    }

    public function test_orders_of_other_customers_are_not_returned(): void
    {
        $this->seedOrder(['phone' => '081234567890']);
        $this->seedOrder(['phone' => '081299999999', 'code' => 'RT-261022-OTHER']);

        $otpResult = $this->requestOtp('081234567890');
        $otpCode = $otpResult['otp_code'];

        $lookupResult = $this->lookupWithOtp('081234567890', $otpCode);
        $response = $lookupResult['response'];

        $response->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.code', 'RT-261022-A1IZW');
    }

    public function test_lookup_returns_basic_fields(): void
    {
        $this->seedOrder();

        $otpResult = $this->requestOtp('081234567890');
        $otpCode = $otpResult['otp_code'];

        $lookupResult = $this->lookupWithOtp('081234567890', $otpCode);
        $response = $lookupResult['response'];

        $response->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.code', 'RT-261022-A1IZW')
            ->assertJsonPath('orders.0.service', 'Ambil Sendiri')
            ->assertJsonPath('orders.0.status', 'pending')
            ->assertJsonPath('orders.0.total', 7000)
            ->assertJsonStructure(['orders' => [['created_at', 'updated_at']]]);
    }

    public function test_lookup_includes_updated_at(): void
    {
        $this->seedOrder();

        $otpResult = $this->requestOtp('081234567890');
        $otpCode = $otpResult['otp_code'];

        $lookupResult = $this->lookupWithOtp('081234567890', $otpCode);
        $response = $lookupResult['response'];

        $response->assertOk()
            ->assertJsonStructure(['orders' => [['updated_at']]]);
    }

    public function test_otp_cannot_be_requested_repeatedly_for_the_same_phone(): void
    {
        $this->seedOrder();

        $this->requestOtp('081234567890');

        // A second immediate request must be refused, not silently re-sent.
        $this->postJson('/api/orders/lookup/otp', ['phone' => '081234567890'])
            ->assertStatus(429);
    }

    public function test_otp_is_burned_after_three_wrong_attempts(): void
    {
        $this->seedOrder();

        $otpResult = $this->requestOtp('081234567890');
        $otpCode = $otpResult['otp_code'];

        for ($i = 0; $i < 3; $i++) {
            $this->lookupWithOtp('081234567890', '000000')['response']
                ->assertStatus(422);
        }

        // The real code must no longer work once the attempt budget is spent.
        $this->lookupWithOtp('081234567890', $otpCode)['response']
            ->assertStatus(422);
    }

    public function test_otp_code_cannot_be_replayed_after_successful_lookup(): void
    {
        $this->seedOrder();

        $otpResult = $this->requestOtp('081234567890');
        $otpCode = $otpResult['otp_code'];

        $this->lookupWithOtp('081234567890', $otpCode)['response']->assertOk();

        // Reusing a consumed code must fail.
        $this->lookupWithOtp('081234567890', $otpCode)['response']->assertStatus(422);
    }
}
