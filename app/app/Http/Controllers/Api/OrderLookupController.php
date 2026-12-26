<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LookupOrderRequest;
use App\Http\Requests\RequestOtpRequest;
use App\Services\EventLogger;
use App\Services\OtpDeliveryService;
use App\Services\OtpService;
use App\Services\WhatsAppLinkService;
use App\Support\CurrentStore;
use App\Support\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

/**
 * Lets a customer look up their own orders by phone number.
 *
 * No customer account exists, so the phone number + OTP is the identity key.
 * The response is limited to fields a customer may see about their own order.
 */
class OrderLookupController extends Controller
{
    /**
     * Maximum number of orders returned for a single lookup.
     */
    private const LIMIT = 20;

    public function __construct(
        private readonly OtpService $otp,
        private readonly WhatsAppLinkService $whatsappLinks,
        private readonly OtpDeliveryService $otpDelivery,
    ) {}

    /**
     * Request an OTP for the given phone number.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function requestOtp(RequestOtpRequest $request)
    {
        abort_unless(config('store.order_lookup'), 404);

        $phone = $this->normalizePhone($request->validated()['phone']);

        $code = $this->otp->generate($phone);

        // The service refuses when the same phone number asks again too soon or
        // too often — that is an abuse signal, not a server error.
        if ($code === null) {
            EventLogger::rejected('order.lookup.otp_throttled', [
                'phone_masked' => self::maskPhonePublic($phone),
            ]);

            return Response::json([
                'message' => 'Kode OTP baru saja dikirim. Tunggu sebentar sebelum meminta lagi.',
            ], 429);
        }

        $this->otpDelivery->send($phone, $code, CurrentStore::setting('store_name'));

        EventLogger::success('order.lookup.otp_requested', [
            'phone_masked' => self::maskPhonePublic($phone),
        ]);

        $response = ['message' => 'Kode OTP telah dikirim ke WhatsApp Anda'];

        // Only expose the code outside production, where no delivery channel
        // exists yet. Production must never return it.
        if (app()->environment('local', 'testing')) {
            $response['otp_code'] = $code;
        }

        return Response::json($response);
    }

    /**
     * Return the orders that belong to the given phone number (verified by OTP).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(LookupOrderRequest $request)
    {
        abort_unless(config('store.order_lookup'), 404);

        $validated = $request->validated();
        $phone = $this->normalizePhone($validated['phone']);
        $otpCode = $validated['otp_code'];

        if (! $this->otp->verify($phone, $otpCode)) {
            EventLogger::rejected('order.lookup.failed', [
                'phone_masked' => self::maskPhonePublic($phone),
                'reason' => 'invalid_otp',
            ]);

            return Response::json(['message' => 'Kode OTP salah atau sudah kedaluwarsa'], 422);
        }

        $rows = CurrentStore::table('orders')
            ->whereIn('phone', $this->phoneVariants($phone))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get(['code', 'service', 'status', 'total', 'created_at', 'updated_at']);

        $orders = $rows->map(fn ($row) => [
            'code' => $row->code,
            'service' => $row->service,
            'status' => $row->status,
            'status_label' => OrderStatus::label($row->status),
            'total' => (int) $row->total,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ])->values()->all();

        EventLogger::success('order.lookup', [
            'phone_masked' => self::maskPhonePublic($phone),
            'orders_found' => count($orders),
        ]);

        return Response::json(['orders' => $orders]);
    }

    /**
     * Normalize any accepted Indonesian phone format to the 08... form.
     */
    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    /**
     * Mask a phone number for public display. Keeps only the last 4 digits
     * so lookups cannot be reverse-engineered to a real caller.
     */
    public static function maskPhonePublic(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        return $digits === '' ? '****' : str_repeat('*', max(0, strlen($digits) - 4)).substr($digits, -4);
    }

    /**
     * All stored representations of one phone number.
     *
     * @return array<int, string>
     */
    private function phoneVariants(string $phone): array
    {
        return array_values(array_unique([$phone, '62'.substr($phone, 1)]));
    }

    /**
     * Keep only customer-safe line item fields.
     *
     * @return array<int, array<string, mixed>>
     */
    private function items(mixed $raw): array
    {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;

        if (! is_array($decoded)) {
            return [];
        }

        $items = [];

        foreach ($decoded as $item) {
            if (! is_array($item)) {
                continue;
            }

            $options = [];

            if (is_array($item['options'] ?? null)) {
                foreach ($item['options'] as $key => $value) {
                    if (is_scalar($value)) {
                        $options[(string) $key] = (string) $value;
                    }
                }
            }

            $items[] = [
                'name' => (string) ($item['name'] ?? ''),
                'quantity' => (int) ($item['quantity'] ?? 0),
                'options' => $options,
                'note' => isset($item['note']) ? (string) $item['note'] : null,
                'unit_price' => (int) ($item['unit_price'] ?? 0),
                'subtotal' => (int) ($item['subtotal'] ?? 0),
            ];
        }

        return $items;
    }

    /**
     * Render the tracking form, or open the order when the form was submitted.
     * Customers paste either the whole link from WhatsApp or just its token.
     */
    public function showForm(Request $request)
    {
        $input = $request->query('token');

        if (is_string($input) && trim($input) !== '') {
            if (preg_match('~(?<![A-Za-z0-9])[A-Za-z0-9]{64}(?![A-Za-z0-9])~', $input, $match)) {
                return redirect()->to(CurrentStore::url('/track/'.$match[0]));
            }

            return view('track-not-found');
        }

        $settings = $this->settings();

        EventLogger::success('track.form', [
            'code' => null,
        ]);

        return view('track', [
            'settings' => $settings,
            'code' => null,
        ]);
    }

    public function showPublic(string $token)
    {
        $settings = $this->settings();
        EventLogger::success('track.viewed', ['token_hash' => hash('sha256', $token)]);

        $order = CurrentStore::table('orders')
            ->where('tracking_token_hash', hash('sha256', $token))
            ->first([
                'code', 'customer_name', 'service',
                'subtotal', 'service_fee', 'total', 'status', 'items',
                'delivery_distance_meters', 'created_at', 'updated_at',
            ]);

        if (! $order) {
            return view('track-not-found');
        }

        return view('track', [
            'code' => $order->code,
            'name' => $this->maskName($order->customer_name),
            'service' => $order->service,
            'subtotal' => (int) $order->subtotal,
            'service_fee' => (int) $order->service_fee,
            'total' => (int) $order->total,
            'status' => $order->status,
            'status_label' => OrderStatus::label($order->status),
            'items' => $this->items($order->items),
            'delivery_distance_meters' => $order->delivery_distance_meters,
            'created_at' => $order->created_at,
            'updated_at' => $order->updated_at,
            'whatsapp' => $this->whatsappLinks->number($settings),
            'settings' => $settings,
        ]);
    }

    /**
     * Mask a customer name for the public tracking page.
     * Keeps only the first initial so the page is not a PII leak.
     */
    private function maskName(string $name): string
    {
        $first = explode(' ', trim($name))[0] ?? '';

        return $first === '' ? '***' : mb_substr($first, 0, 1).'***';
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return CurrentStore::settings()->all();
    }
}
