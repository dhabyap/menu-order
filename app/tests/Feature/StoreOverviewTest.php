<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Services\StoreOverview;
use App\Support\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreOverviewTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    private function order(array $values = []): int
    {
        return DB::table('orders')->insertGetId($values + [
            'store_id' => 1, 'code' => 'T-'.(++$this->sequence), 'customer_name' => 'Rani', 'phone' => '081234567890',
            'service' => 'Ambil Sendiri', 'subtotal' => 10000, 'service_fee' => 0, 'total' => 10000, 'status' => 'pending',
            'items' => json_encode([['name' => 'Teh', 'quantity' => 2]]), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_figures_leave_out_cancelled_orders_and_other_stores(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $other = Store::create(['slug' => 'kopi', 'name' => 'Kopi', 'active' => true]);
        $this->order();
        $this->order(['total' => 99000, 'status' => 'cancelled']);
        $this->order(['total' => 77000, 'store_id' => $other->id]);
        $this->order(['total' => 30000, 'status' => 'completed', 'created_at' => now()->subDays(6)]);
        $this->order(['total' => 20000, 'status' => 'completed', 'created_at' => now()->subDays(7)]);

        CurrentStore::set(Store::find(1));
        $data = app(StoreOverview::class)->data();

        $this->assertSame(['value' => 10000, 'orders' => 1], $data['today']);
        $this->assertSame(['value' => 40000, 'previous' => 20000], $data['week']);
        $this->assertSame(20000, $data['average']);
        $this->assertSame(60000, $data['days']->sum('value'));
        $this->assertSame(['pending' => 1, 'processing' => 0, 'completed' => 2, 'cancelled' => 1], $data['counts']);
        $this->assertSame(6, $data['best']->first()['quantity']);
        $this->assertCount(1, $data['queue']);
    }

    public function test_axis_covers_the_highest_day_with_a_round_number(): void
    {
        foreach ([0 => 0, 9 => 10, 10000 => 10000, 10001 => 20000, 286000 => 400000, 999999 => 1000000] as $value => $axis) {
            $this->assertSame($axis, StoreOverview::axisMax($value));
        }
    }

    public function test_dashboard_offers_the_next_step_and_a_customer_chat(): void
    {
        $this->order(['customer_name' => '<b>Rani</b>']);
        $done = $this->order(['status' => 'completed', 'phone' => '123']);
        $this->actingAs($this->admin(), 'admin');

        $this->get('/admin/overview')->assertOk()
            ->assertSee('1 pesanan menunggu')
            ->assertSee('data-order-status="processing"', false)
            ->assertSee('https://wa.me/6281234567890?text=', false)
            ->assertDontSee('<b>Rani</b>', false);

        $this->getJson("/admin/orders/{$done}")->assertJson(['next' => null, 'can_cancel' => false, 'chat_url' => null]);
        $this->getJson('/admin/orders')->assertJsonPath('counts.pending', 1);
    }

    public function test_cancelling_needs_a_reason_and_keeps_it(): void
    {
        $id = $this->order();
        $this->actingAs($this->admin(), 'admin');

        $this->patchJson("/admin/orders/{$id}/status", ['status' => 'cancelled'])->assertUnprocessable();
        $this->patchJson("/admin/orders/{$id}/status", ['status' => 'cancelled', 'cancel_reason' => 'Bahan sedang habis'])->assertOk();
        $this->getJson("/admin/orders/{$id}")->assertJson(['status' => 'cancelled', 'status_reason' => 'Bahan sedang habis']);
    }

    public function test_new_store_sees_what_is_missing(): void
    {
        $this->actingAs($this->admin(), 'admin');

        $this->get('/admin')->assertOk()->assertSee('Belum ada pesanan')->assertSee('Tambahkan menu pertama')->assertSee('Pasang logo toko');
    }

    public function test_guests_cannot_read_the_overview(): void
    {
        $this->get('/admin/overview')->assertRedirect('/admin/login');
    }

    public function test_phone_lookup_is_hidden_and_closed_when_disabled(): void
    {
        config(['store.order_lookup' => false]);
        $this->get('/toko')->assertOk()->assertDontSee('Cek pesanan', false)->assertDontSee('historyDrawer', false);
        $this->postJson('/api/orders/lookup/otp', ['phone' => '081234567890'])->assertNotFound();
        $this->postJson('/api/orders/lookup', ['phone' => '081234567890', 'otp_code' => '123456'])->assertNotFound();
        $this->get('/toko/track')->assertOk();

        config(['store.order_lookup' => true]);
        $this->get('/toko')->assertSee('id="historyDrawer"', false);
    }
}
