<?php

namespace App\Services;

use App\Support\CurrentStore;
use Illuminate\Support\Carbon;

/**
 * Builds the WhatsApp hand-off for a saved order.
 *
 * One place owns the message format and the number normalisation, so the
 * checkout API response, the confirmation page and any future sender cannot
 * drift apart.
 */
class WhatsAppLinkService
{
    /**
     * Store WhatsApp number as digits only, in international form.
     *
     * @param  array<string, mixed>|null  $settings
     */
    public function number(?array $settings = null): string
    {
        $settings ??= $this->settings();

        $raw = trim((string) ($settings['whatsapp'] ?? ''));
        if ($raw === '') {
            $raw = CurrentStore::fallbackWhatsApp();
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
    public function settings(): array
    {
        return CurrentStore::settings()->all();
    }

    public function storeName(?array $settings = null): string
    {
        $settings ??= $this->settings();

        return trim((string) ($settings['store_name'] ?? '')) ?: 'Toko';
    }

    /**
     * wa.me deep link, or null when the store has no number configured.
     */
    public function url(string $number, string $message): ?string
    {
        // rawurlencode, not urlencode: a "+" in a query string is only a space
        // for form-encoded bodies, and WhatsApp would show it literally.
        return $number === ''
            ? null
            : "https://wa.me/{$number}?text=".rawurlencode($message);
    }

    /**
     * Opens a chat with the customer of a stored order, or null when the
     * saved phone number cannot be a WhatsApp number.
     */
    public function customerUrl(object $order): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $order->phone) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }
        if (strlen($digits) < 10 || strlen($digits) > 15) {
            return null;
        }

        return $this->url($digits, "Halo {$order->customer_name}, ini {$this->storeName()}. Soal pesananmu #{$order->code}: ");
    }

    /**
     * Order summary formatted for WhatsApp.
     *
     * @param  array<string, mixed>  $order
     * @param  array<int, array<string, mixed>>  $items
     */
    public function message(array $order, array $items, string $storeName, ?string $trackingToken = null): string
    {
        $itemsText = collect($items)->map(function ($item, $index) {
            $options = collect($item['options'] ?? [])->implode(', ');
            $note = ! empty($item['note']) ? "\n   Catatan: {$item['note']}" : '';
            $lineTotal = $item['subtotal'] ?? ($item['unit_price'] ?? 0) * ($item['quantity'] ?? 0);

            return ($index + 1).'. *'.($item['name'] ?? '').'* (x'.($item['quantity'] ?? 1).') - '
                .number_format((int) $lineTotal, 0, ',', '.')
                ."\n   Varian: ".($options ?: '-').$note;
        })->join("\n\n");

        $service = $order['service'] ?? 'Ambil Sendiri';
        $serviceFee = (int) ($order['service_fee'] ?? 0);
        $total = (int) ($order['total'] ?? 0);
        $subtotal = (int) ($order['subtotal'] ?? 0);

        $msg = "*PESANAN BARU - {$storeName}*\n";
        $msg .= 'Kode: *#'.($order['code'] ?? '')."*\n";
        $msg .= 'Waktu: '.Carbon::parse($order['created_at'] ?? now())->format('d/m/Y H:i')."\n";
        $msg .= "-------------------------------------\n";
        $msg .= "*Data Pemesan:*\n";
        $msg .= 'Nama: *'.($order['customer_name'] ?? '')."*\n";
        $msg .= 'No. HP: '.($order['phone'] ?? '')."\n";
        $msg .= "Layanan: *{$service}*\n";

        if ($service === 'Antar') {
            $msg .= 'Alamat Antar: '.($order['address'] ?? '')."\n";
        }
        if (! empty($order['note'])) {
            $msg .= 'Catatan: "'.$order['note'].'"'."\n";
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

        if ($trackingToken !== null && $trackingToken !== '') {
            $msg .= 'Lacak pesanan: '.CurrentStore::url("/track/{$trackingToken}")."\n";
        }

        $msg .= 'Pesanan tersimpan dengan kode '.($order['code'] ?? '').'. Terima kasih.';

        return $msg;
    }
}
