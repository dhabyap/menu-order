<?php

namespace App\Services;

use App\Support\CurrentStore;
use App\Support\StoreHours;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Calculates and persists customer orders.
 *
 * All prices are resolved from the database so the client can never
 * dictate the amount that gets charged.
 */
class OrderService
{
    public function __construct(
        private readonly DeliveryQuoteService $deliveryQuotes,
        private readonly WhatsAppLinkService $whatsappLinks,
    ) {}

    /**
     * Validation messages that the API contract exposes to customers.
     */
    public const MESSAGE_ADDRESS_REQUIRED = 'Alamat wajib diisi untuk layanan antar.';

    public const MESSAGE_PRODUCT_UNAVAILABLE = 'Menu tidak tersedia.';

    public const MESSAGE_STORE_CLOSED = 'Toko sedang tutup. Jam buka: %s - %s.';

    public const MESSAGE_OPTION_REQUIRED = 'Pilih satu opsi untuk setiap kelompok pilihan.';

    public const MESSAGE_OPTION_INVALID = 'Opsi menu tidak valid.';

    public const MESSAGE_WHATSAPP_NOT_CONFIGURED = 'Pesanan belum disimpan karena nomor WhatsApp toko belum diatur. Silakan hubungi pengelola toko.';

    /**
     * Create an order from validated checkout data.
     *
     * @param  array<string, mixed>  $data
     * @return array{id: int, code: string, total: int, whatsapp: ?string}
     *
     * @throws RuntimeException when the order cannot be fulfilled.
     */
    public function create(array $data): array
    {
        $clientToken = trim((string) ($data['client_token'] ?? ''));

        // Retrying the same checkout (double click, lost response, popup retry)
        // must return the order that was already saved instead of creating a duplicate.
        if ($clientToken !== '') {
            $existing = CurrentStore::table('orders')->where('client_token', $clientToken)->first();
            if ($existing) {
                EventLogger::success('order.duplicate', [
                    'order_id' => $existing->id,
                    'client_token' => $clientToken,
                ]);

                return $this->resultFromOrder($existing);
            }
        }

        if ($data['service'] === 'Antar' && empty($data['address'])) {
            EventLogger::rejected('order.rejected', ['reason' => 'address_required']);
            throw new RuntimeException(self::MESSAGE_ADDRESS_REQUIRED);
        }

        try {
            $this->ensureStoreIsOpen();
            $deliveryQuote = null;
            if ($data['service'] === 'Antar' && ! empty($data['delivery_quote_id'])) {
                $deliveryQuote = $this->deliveryQuotes->validateQuote($data['delivery_quote_id'], $data['address']);
            }

            $products = CurrentStore::table('products')
                ->whereIn('prototype_id', collect($data['items'])->pluck('product_id'))
                ->where('available', true)
                ->get()
                ->keyBy('prototype_id');

            if ($products->count() !== count($data['items'])) {
                EventLogger::rejected('order.rejected', ['reason' => 'product_unavailable']);
                throw new RuntimeException(self::MESSAGE_PRODUCT_UNAVAILABLE);
            }

            [$items, $subtotal] = $this->buildItems($data['items'], $products);

            $deliveryFee = CurrentStore::setting('delivery_fee');
            $whatsapp = $this->resolveWhatsApp();
            if ($whatsapp === '') {
                EventLogger::rejected('order.rejected', ['reason' => 'whatsapp_not_configured']);
                throw new RuntimeException(self::MESSAGE_WHATSAPP_NOT_CONFIGURED);
            }

            $fee = $data['service'] === 'Antar'
                ? (int) ($deliveryQuote['fee'] ?? $deliveryFee ?? config('store.delivery_fee', 0))
                : 0;
            $baseFeeSnapshot = $deliveryQuote['base_fee'] ?? ($data['service'] === 'Antar' ? $fee : 0);
            $variableFeeSnapshot = $deliveryQuote ? max(0, $fee - (int) $baseFeeSnapshot) : 0;
            $total = $subtotal + $fee;
            $code = 'RT-'.now()->format('ymd').'-'.Str::upper(Str::random(5));

            // Private tracking token: the plain value is returned to the
            // customer once, only its hash is persisted.
            $trackingToken = Str::random(64);

            // When quote is an estimate, require explicit customer acceptance
            if (($deliveryQuote['is_estimate'] ?? false) && empty($data['delivery_quote_accepted'])) {
                EventLogger::rejected('order.rejected', ['reason' => 'delivery_quote_estimate']);
                throw new RuntimeException('Ongkir ini masih estimasi. Centang konfirmasi estimasi ongkir untuk melanjutkan.');
            }

            $quoteSource = $deliveryQuote['quote_source'] ?? null;
            $isEstimate = (bool) ($deliveryQuote['is_estimate'] ?? false);
            $deliveryLat = $deliveryQuote['lat'] ?? null;
            $deliveryLon = $deliveryQuote['lon'] ?? null;
            $confirmedAt = $deliveryQuote !== null ? now() : null;

            try {
                $id = DB::table('orders')->insertGetId([
                    'store_id' => CurrentStore::id(),
                    'code' => $code,
                    'client_token' => $clientToken !== '' ? $clientToken : null,
                    'tracking_token_hash' => hash('sha256', $trackingToken),
                    'tracking_token_encrypted' => Crypt::encryptString($trackingToken),
                    'customer_name' => $data['name'],
                    'phone' => $data['phone'],
                    'address' => $data['address'] ?? null,
                    'service' => $data['service'],
                    'note' => $data['note'] ?? null,
                    'subtotal' => $subtotal,
                    'service_fee' => $fee,
                    'delivery_distance_meters' => $deliveryQuote['distance_meters'] ?? null,
                    'delivery_base_fee' => $baseFeeSnapshot,
                    'delivery_variable_fee' => $variableFeeSnapshot,
                    'delivery_quote_source' => $quoteSource,
                    'delivery_is_estimate' => $isEstimate,
                    'delivery_lat' => $deliveryLat,
                    'delivery_lon' => $deliveryLon,
                    'delivery_confirmed_at' => $confirmedAt,
                    'total' => $total,
                    'status' => 'pending',
                    'items' => json_encode($items),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                EventLogger::success('order.created', [
                    'order_id' => $id,
                    'code' => $code,
                    'total' => $total,
                    'service' => $data['service'],
                    'items_count' => count($items),
                    'quote_source' => $quoteSource,
                    'is_estimate' => $isEstimate,
                ]);
            } catch (QueryException $e) {
                // A concurrent request may have inserted the same token first.
                if ($clientToken !== '') {
                    $existing = CurrentStore::table('orders')->where('client_token', $clientToken)->first();
                    if ($existing) {
                        return $this->resultFromOrder($existing);
                    }
                }

                EventLogger::fail('order.db_failed', [
                    'sql_state' => $e->getSqlState(),
                    'client_token' => $clientToken,
                ]);

                throw new RuntimeException('Tidak dapat menyimpan pesanan. Silakan coba lagi beberapa saat lagi.', $e->getCode(), $e);
            }

            return [
                'id' => $id,
                'code' => $code,
                'tracking_token' => $trackingToken,
                'tracking_url' => CurrentStore::url("/track/{$trackingToken}"),
                'customer_name' => $data['name'],
                'phone' => $data['phone'],
                'address' => $data['address'] ?? null,
                'service' => $data['service'],
                'note' => $data['note'] ?? null,
                'subtotal' => $subtotal,
                'service_fee' => $fee,
                'total' => $total,
                'delivery_distance_meters' => $deliveryQuote['distance_meters'] ?? null,
                'items' => $items,
                'whatsapp' => $whatsapp,
                'whatsapp_url' => $this->whatsappUrl([
                    'code' => $code,
                    'customer_name' => $data['name'],
                    'phone' => $data['phone'],
                    'address' => $data['address'] ?? null,
                    'service' => $data['service'],
                    'note' => $data['note'] ?? null,
                    'subtotal' => $subtotal,
                    'service_fee' => $fee,
                    'total' => $total,
                    'created_at' => now(),
                ], $items, $trackingToken, $whatsapp),
            ];
        } catch (RuntimeException $e) {
            // Business rejections already logged at their throw site.
            throw $e;
        }
    }

    /**
     * Rebuild the checkout response for an order that already exists.
     *
     * @return array<string, mixed>
     */
    private function resultFromOrder(object $order): array
    {
        $items = is_string($order->items) ? json_decode($order->items, true) : $order->items;
        $items = is_array($items) ? $items : [];
        $trackingToken = $this->decryptTrackingToken($order->tracking_token_encrypted ?? null);
        $whatsapp = $this->resolveWhatsApp();

        return [
            'id' => (int) $order->id,
            'code' => $order->code,
            'tracking_token' => $trackingToken,
            'tracking_url' => $trackingToken ? CurrentStore::url("/track/{$trackingToken}") : null,
            'customer_name' => $order->customer_name,
            'phone' => $order->phone,
            'address' => $order->address,
            'service' => $order->service,
            'note' => $order->note,
            'subtotal' => (int) $order->subtotal,
            'service_fee' => (int) $order->service_fee,
            'total' => (int) $order->total,
            'delivery_distance_meters' => $order->delivery_distance_meters ?? null,
            'items' => $items,
            'whatsapp' => $whatsapp,
            'whatsapp_url' => $this->whatsappUrl([
                'code' => $order->code,
                'customer_name' => $order->customer_name,
                'phone' => $order->phone,
                'address' => $order->address,
                'service' => $order->service,
                'note' => $order->note,
                'subtotal' => (int) $order->subtotal,
                'service_fee' => (int) $order->service_fee,
                'total' => (int) $order->total,
                'created_at' => $order->created_at,
            ], $items, $trackingToken, $whatsapp),
        ];
    }

    /**
     * wa.me deep link for an order, or null when no store number is set.
     *
     * @param  array<string, mixed>  $order
     * @param  array<int, array<string, mixed>>  $items
     */
    private function whatsappUrl(array $order, array $items, ?string $trackingToken, string $whatsapp): ?string
    {
        if ($whatsapp === '') {
            return null;
        }

        return $this->whatsappLinks->url(
            $whatsapp,
            $this->whatsappLinks->message($order, $items, $this->whatsappLinks->storeName(), $trackingToken),
        );
    }

    /**
     * Recover the tracking token for an order that was returned twice.
     *
     * Retries must present the same link as the original response, otherwise a
     * lost response would leave the customer without a working tracking URL.
     */
    private function decryptTrackingToken(?string $encrypted): ?string
    {
        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            // A rotated APP_KEY makes old tokens unreadable. The order itself
            // is unaffected; only the tracking link cannot be re-sent.
            return null;
        }
    }

    private function resolveWhatsApp(): string
    {
        $whatsapp = trim((string) CurrentStore::setting('whatsapp'));

        return $whatsapp !== '' ? $whatsapp : CurrentStore::fallbackWhatsApp();
    }

    /**
     * Resolve line items and their prices from the stored product data.
     *
     * @param  array<int, array<string, mixed>>  $requestedItems
     * @param  \Illuminate\Support\Collection<string, \stdClass>  $products
     * @return array{0: array<int, array<string, mixed>>, 1: int}
     *
     * @throws RuntimeException when an option is missing or unknown.
     */
    private function buildItems(array $requestedItems, $products): array
    {
        $items = [];
        $subtotal = 0;

        foreach ($requestedItems as $row) {
            $product = $products[$row['product_id']];
            $availableOptions = $product->options ? json_decode($product->options, true) : [];
            $options = $row['options'] ?? [];
            $extra = 0;

            if (count($options) !== count($availableOptions)) {
                EventLogger::rejected('order.rejected', ['reason' => 'option_required']);
                throw new RuntimeException(self::MESSAGE_OPTION_REQUIRED);
            }

            foreach ($options as $group => $choice) {
                $valid = collect($availableOptions)->firstWhere('name', $group);
                $option = $valid ? collect($valid['options'])->firstWhere('label', $choice) : null;

                if (! $option) {
                    EventLogger::rejected('order.rejected', ['reason' => 'option_invalid']);
                    throw new RuntimeException(self::MESSAGE_OPTION_INVALID);
                }

                $extra += (int) ($option['price'] ?? 0);
            }

            $unit = $product->price + $extra;
            $line = $unit * $row['quantity'];
            $subtotal += $line;

            $note = trim((string) ($row['note'] ?? ''));

            $items[] = [
                'product_id' => $product->id,
                'name' => $product->name,
                'options' => $options,
                'note' => $note !== '' ? $note : null,
                'unit_price' => $unit,
                'quantity' => $row['quantity'],
                'subtotal' => $line,
            ];
        }

        return [$items, $subtotal];
    }

    private function ensureStoreIsOpen(): void
    {
        $settings = CurrentStore::table('store_settings')
            ->whereIn('key', ['open_time', 'close_time'])
            ->pluck('value', 'key')
            ->all();

        $hours = StoreHours::fromSettings($settings);

        if (! $hours->isOpen()) {
            EventLogger::rejected('order.rejected', [
                'reason' => 'store_closed',
                'context' => ['open_time' => $hours->openTime(), 'close_time' => $hours->closeTime()],
            ]);
            throw new RuntimeException(sprintf(
                self::MESSAGE_STORE_CLOSED,
                $hours->openTime(),
                $hours->closeTime(),
            ));
        }
    }
}
