<?php

namespace App\Http\Controllers;

use App\Services\EventLogger;
use App\Services\WhatsAppLinkService;
use App\Support\CurrentStore;
use App\Support\OrderStatus;

/**
 * Displays the order confirmation page after a successful checkout.
 *
 * The page is keyed by the private tracking token, never by the short order
 * code: the code is guessable, the token is not, and this page shows PII.
 *
 * The normal checkout flow opens WhatsApp directly and sends the customer to
 * /track/{token}; this page remains the recovery path when that hand-off is
 * blocked, and for anyone who opens the confirmation link again.
 */
class CheckoutSuccessController extends Controller
{
    public function __construct(private readonly WhatsAppLinkService $whatsappLinks) {}

    public function __invoke(string $token)
    {
        $order = CurrentStore::table('orders')
            ->where('tracking_token_hash', hash('sha256', $token))
            ->first();

        if (! $order) {
            EventLogger::rejected('checkout.success.not_found', [
                'token_hash' => hash('sha256', $token),
            ]);

            return response()->view('track-not-found', [
                'code' => null,
                'settings' => $this->whatsappLinks->settings(),
            ], 404);
        }

        $items = (is_string($order->items) ? json_decode($order->items, true) : $order->items) ?? [];

        $settings = $this->whatsappLinks->settings();
        $storeName = $this->whatsappLinks->storeName($settings);
        $whatsapp = $this->whatsappLinks->number($settings);

        $message = $this->whatsappLinks->message((array) $order, $items, $storeName, $token);
        $waUrl = $this->whatsappLinks->url($whatsapp, $message);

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
            'trackingUrl' => CurrentStore::url("/track/{$token}"),
        ]);
    }
}
