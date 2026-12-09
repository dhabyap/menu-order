<?php

namespace App\Http\Controllers;

use App\Services\EventLogger;
use App\Support\OrderStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Displays the order confirmation page after a successful checkout.
 *
 * The page shows the order summary and provides a "Kirim ke WhatsApp" button
 * that opens wa.me with the pre-formatted message. This replaces the old
 * flow where we redirected directly to WhatsApp, which made it hard to
 * recover if the user closed the tab or WhatsApp failed to open.
 *
 * The page is keyed by the private tracking token, never by the short order
 * code: the code is guessable, the token is not, and this page shows PII.
 */
class CheckoutSuccessController extends Controller
{
    public function __invoke(string $token)
    {
        $order = DB::table('orders')
            ->where('tracking_token_hash', hash('sha256', $token))
            ->first();

        if (! $order) {
            EventLogger::rejected('checkout.success.not_found', [
                'token_hash' => hash('sha256', $token),
            ]);

            return response()->view('track-not-found', [
                'code' => null,
                'settings' => $this->settings(),
            ], 404);
        }

        $items = (is_string($order->items) ? json_decode($order->items, true) : $order->items) ?? [];

        $settings = $this->settings();
        $storeName = trim((string) ($settings['store_name'] ?? '')) ?: 'Toko';
        $whatsapp = $this->resolveWhatsApp($settings);

        $message = $this->buildWhatsAppMessage($order, $items, $storeName, $token);
        $waUrl = $whatsapp === ''
            ? null
            : "https://wa.me/{$whatsapp}?text=".urlencode($message);

        EventLogger::success('checkout.success.viewed', [
            'order_id' => $order->id,
            'code' => $order->code,
            'whatsapp_configured' => $whatsapp !== '',
        ]);

        $order->status_label = OrderStatus::label($order->status);

        return view('checkout.success', [
            'order' => $order,
            'items' => $items,
            'message' => $message,
            'waUrl' => $waUrl,
            'storeName' => $storeName,
            'whatsappNumber' => $whatsapp,
            'trackingUrl' => url("/track/{$token}"),
        ]);
    }

    /**
     * Store WhatsApp number, digits only, in international form.
     *
     * @param  array<string, mixed>  $settings
     */
    private function resolveWhatsApp(array $settings): string
    {
        $raw = trim((string) ($settings['whatsapp'] ?? ''));
        if ($raw === '') {
            $raw = trim((string) config('store.whatsapp', ''));
        }

        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        return $digits;
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return Schema::hasTable('store_settings')
            ? DB::table('store_settings')->pluck('value', 'key')->all()
            : [];
    }

    private function buildWhatsAppMessage(object $order, array $items, string $storeName, string $token): string
    {
        $itemsText = collect($items)->map(function ($item, $index) {
            $options = collect($item['options'] ?? [])->implode(', ');
            $note = ! empty($item['note']) ? "\n   Catatan: {$item['note']}" : '';
            $lineTotal = $item['subtotal'] ?? ($item['unit_price'] ?? 0) * ($item['quantity'] ?? 0);

            return ($index + 1).'. *'.$item['name'].'* (x'.($item['quantity'] ?? 1).') - '
                .number_format($lineTotal, 0, ',', '.')
                ."\n   Varian: ".($options ?: '-').$note;
        })->join("\n\n");

        $service = $order->service ?? 'Ambil Sendiri';
        $serviceFee = (int) ($order->service_fee ?? 0);
        $total = (int) ($order->total ?? 0);
        $subtotal = (int) ($order->subtotal ?? 0);

        $msg = "*PESANAN BARU - {$storeName}*\n";
        $msg .= "Kode: *#{$order->code}*\n";
        $msg .= 'Waktu: '.Carbon::parse($order->created_at ?? now())->format('d/m/Y H:i')."\n";
        $msg .= "-------------------------------------\n";
        $msg .= "*Data Pemesan:*\n";
        $msg .= "Nama: *{$order->customer_name}*\n";
        $msg .= "No. HP: {$order->phone}\n";
        $msg .= "Layanan: *{$service}*\n";

        if ($service === 'Antar') {
            $msg .= "Alamat Antar: {$order->address}\n";
        }
        if (! empty($order->note)) {
            $msg .= "Catatan: \"{$order->note}\"\n";
        }

        $msg .= "-------------------------------------\n";
        $msg .= "*Rincian Menu:*\n";
        $msg .= $itemsText."\n\n";
        $msg .= "-------------------------------------\n";
        $msg .= '*Subtotal: '.number_format($subtotal, 0, ',', '.')."*\n";

        if ($service === 'Antar') {
            $msg .= 'Ongkos antar: '.number_format($serviceFee, 0, ',', '.')."\n";
        }

        $msg .= "\n*Total: ".number_format($total, 0, ',', '.')."*\n\n";

        if ($service === 'Antar') {
            $msg .= "Ongkos antar final dikonfirmasi via WhatsApp setelah pesanan masuk.\n";
        }

        $msg .= 'Lacak pesanan: '.url("/track/{$token}")."\n";
        $msg .= "Pesanan tersimpan dengan kode {$order->code}. Terima kasih.";

        return $msg;
    }
}
