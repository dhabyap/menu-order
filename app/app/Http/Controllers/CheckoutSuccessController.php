<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Displays the order confirmation page after a successful checkout.
 *
 * The page shows the order summary and provides a "Kirim ke WhatsApp" button
 * that opens wa.me with the pre-formatted message. This replaces the old
 * flow where we redirected directly to WhatsApp, which made it hard to
 * recover if the user closed the tab or WhatsApp failed to open.
 */
class CheckoutSuccessController extends Controller
{
    public function __invoke(string $code)
    {
        $order = DB::table('orders')
            ->where('code', $code)
            ->firstOrFail();

        $items = (is_string($order->items) ? json_decode($order->items, true) : $order->items) ?? [];

        // Build the same message the old flow sent to WhatsApp
        $message = $this->buildWhatsAppMessage($order, $items);

        $whatsapp = $order->whatsapp ?? preg_replace('/\D/', '', (string) config('store.whatsapp', ''));
        $waUrl = "https://wa.me/{$whatsapp}?text=" . urlencode($message);

        return view('checkout.success', [
            'order' => $order,
            'items' => $items,
            'message' => $message,
            'waUrl' => $waUrl,
        ]);
    }

    private function buildWhatsAppMessage(object $order, array $items): string
    {
        $storeName = config('store.whatsapp_name') ?? 'Racik Tea';
        $itemsText = collect($items)->map(function ($item, $index) {
            $options = collect($item['options'] ?? [])->implode(', ');
            $note = $item['note'] ? "\n   Catatan: {$item['note']}" : '';
            $lineTotal = $item['subtotal'] ?? ($item['unit_price'] ?? 0) * ($item['quantity'] ?? 0);
            return ($index + 1) . '. *' . $item['name'] . '* (x' . ($item['quantity'] ?? 1) . ') - ' . number_format($lineTotal, 0, ',', '.') .
                "\n   Varian: " . ($options ?: '-') . $note;
        })->join("\n\n");

        $service = $order->service ?? 'Ambil Sendiri';
        $serviceFee = $order->service_fee ?? 0;
        $total = $order->total ?? 0;
        $subtotal = $order->subtotal ?? 0;

        $msg = "*PESANAN BARU - {$storeName}*\n";
        $msg .= "Kode: *#{$order->code}*\n";
        $msg .= "Waktu: " . now()->format('d/m/Y H:i') . "\n";
        $msg .= "-------------------------------------\n";
        $msg .= "*Data Pemesan:*\n";
        $msg .= "Nama: *{$order->customer_name}*\n";
        $msg .= "No. HP: {$order->phone}\n";
        $msg .= "Layanan: *{$service}*\n";

        if ($service === 'Antar') {
            $msg .= "Alamat Antar: {$order->address}\n";
        }
        if ($order->note) {
            $msg .= "Catatan: \"{$order->note}\"\n";
        }

        $msg .= "-------------------------------------\n";
        $msg .= "*Rincian Menu:*\n";
        $msg .= $itemsText . "\n\n";
        $msg .= "-------------------------------------\n";
        $msg .= "*Subtotal: " . number_format($subtotal, 0, ',', '.') . "*\n";

        if ($service === 'Antar') {
            $msg .= "Ongkos antar: " . number_format($serviceFee, 0, ',', '.') . "\n";
        }

        $msg .= "\n*Total: " . number_format($total, 0, ',', '.') . "*\n\n";

        if ($service === 'Antar') {
            $msg .= "Ongkos antar final dikonfirmasi via WhatsApp setelah pesanan masuk.\n";
        }

        // Include tracking link if token exists
        if (!empty($order->tracking_token)) {
            $trackingUrl = url("/track/{$order->tracking_token}");
            $msg .= "Lacak pesanan: {$trackingUrl}\n";
        }

        $msg .= "Pesanan tersimpan dengan kode {$order->code}. Terima kasih.";

        return $msg;
    }
}
