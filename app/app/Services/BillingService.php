<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreInvoice;
use App\Models\StoreSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Handles SaaS subscription invoices, payment gateways (Demo, Midtrans, Xendit),
 * payment settlement, and webhook verification.
 */
class BillingService
{
    public function __construct(private readonly PlanService $plans) {}

    public function createInvoice(
        Store $store,
        string $planId,
        string $paymentMethod = 'qris',
        ?string $payerEmail = null,
    ): StoreInvoice {
        $plan = $this->plans->find($planId);
        $amount = (int) ($plan['price'] ?? 0);

        if ($plan['id'] !== $planId || $amount <= 0) {
            throw new InvalidArgumentException('Pilih paket berbayar yang valid.');
        }

        $invoiceNumber = 'INV-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));

        $invoice = StoreInvoice::create([
            'invoice_number' => $invoiceNumber,
            'store_id' => $store->id,
            'plan' => $plan['id'],
            'amount' => $amount,
            'status' => 'pending',
            'payment_method' => $paymentMethod,
            'expires_at' => now()->addHours(24),
        ]);

        $gateway = strtolower((string) config('services.billing.gateway', 'demo'));
        if ($gateway === 'midtrans') {
            $this->attachMidtransCheckout($invoice, $store, $plan['name'], $payerEmail);
        } elseif ($gateway === 'xendit') {
            $this->attachXenditCheckout($invoice, $store, $plan['name'], $payerEmail);
        }

        EventLogger::success('billing.invoice_created', [
            'subject_type' => 'store_invoice',
            'subject_id' => $invoice->id,
            'store_id' => $store->id,
            'plan' => $plan['id'],
            'amount' => $amount,
            'gateway' => $gateway,
        ]);

        return $invoice->fresh();
    }

    public function markPaid(StoreInvoice $invoice, string $method = 'qris', ?string $reference = null): StoreInvoice
    {
        if ($invoice->status === 'paid') {
            return $invoice;
        }

        return DB::transaction(function () use ($invoice, $method, $reference) {
            $store = Store::lockForUpdate()->findOrFail($invoice->store_id);

            $base = $store->subscription_ends_at && $store->subscription_ends_at->isFuture() && $store->plan === $invoice->plan
                ? $store->subscription_ends_at
                : now();
            $endsAt = $base->copy()->addDays(30);

            $invoice->forceFill([
                'status' => 'paid',
                'payment_method' => $method,
                'payment_reference' => $reference ?: ($invoice->payment_reference ?: 'PAY-'.Str::upper(Str::random(8))),
                'paid_at' => now(),
            ])->save();

            StoreSubscription::where('store_id', $store->id)
                ->where('status', 'active')
                ->update(['status' => 'superseded']);

            StoreSubscription::create([
                'store_id' => $store->id,
                'plan' => $invoice->plan,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => $endsAt,
            ]);

            $store->forceFill([
                'plan' => $invoice->plan,
                'subscription_ends_at' => $endsAt,
                'trial_ends_at' => null,
            ])->save();

            EventLogger::success('billing.invoice_paid', [
                'subject_type' => 'store_invoice',
                'subject_id' => $invoice->id,
                'store_id' => $store->id,
                'plan' => $invoice->plan,
                'amount' => $invoice->amount,
            ]);

            return $invoice->fresh();
        });
    }

    public function markExpiredOrFailed(StoreInvoice $invoice, string $status = 'expired'): StoreInvoice
    {
        if ($invoice->status === 'paid') {
            return $invoice;
        }

        $invoice->forceFill(['status' => $status])->save();

        EventLogger::rejected('billing.invoice_'.$status, [
            'subject_type' => 'store_invoice',
            'subject_id' => $invoice->id,
            'store_id' => $invoice->store_id,
        ]);

        return $invoice->fresh();
    }

    public function verifyWebhookSignature(string $rawBody, ?string $signature): bool
    {
        $secret = (string) config('platform.billing_webhook_secret');
        if ($secret === '' || ! is_string($signature) || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $secret);

        return hash_equals($expected, $signature);
    }

    public function verifyMidtransSignature(string $orderId, string $statusCode, string $grossAmount, ?string $signatureKey): bool
    {
        $serverKey = trim((string) config('services.billing.midtrans.server_key'));
        if ($serverKey === '' || ! is_string($signatureKey) || $signatureKey === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $signatureKey);
    }

    public function verifyXenditToken(?string $token): bool
    {
        $expected = trim((string) config('services.billing.xendit.callback_token'));
        if ($expected === '' || ! is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    private function attachMidtransCheckout(StoreInvoice $invoice, Store $store, string $planName, ?string $payerEmail): void
    {
        $serverKey = trim((string) config('services.billing.midtrans.server_key'));
        if ($serverKey === '') {
            $invoice->delete();
            throw new RuntimeException('MIDTRANS_SERVER_KEY belum dikonfigurasi.');
        }

        $baseUrl = config('services.billing.sandbox', true)
            ? 'https://app.sandbox.midtrans.com/snap/v1/transactions'
            : 'https://app.midtrans.com/snap/v1/transactions';

        try {
            $response = Http::timeout(10)
                ->withBasicAuth($serverKey, '')
                ->acceptJson()
                ->post($baseUrl, [
                    'transaction_details' => [
                        'order_id' => $invoice->invoice_number,
                        'gross_amount' => $invoice->amount,
                    ],
                    'item_details' => [[
                        'id' => $invoice->plan,
                        'price' => $invoice->amount,
                        'quantity' => 1,
                        'name' => 'Paket '.$planName.' — '.config('platform.name'),
                    ]],
                    'customer_details' => array_filter([
                        'first_name' => $store->name,
                        'email' => $payerEmail,
                    ]),
                    'callbacks' => [
                        'finish' => url('/admin?tab=langganan'),
                    ],
                ]);
        } catch (Throwable $e) {
            $invoice->delete();
            EventLogger::fail('billing.gateway_failed', ['gateway' => 'midtrans', 'error' => $e->getMessage()]);
            throw new RuntimeException('Tidak dapat terhubung ke gateway pembayaran Midtrans.');
        }

        $body = $response->json();
        if (! $response->successful() || empty($body['redirect_url'])) {
            $invoice->delete();
            EventLogger::fail('billing.gateway_failed', ['gateway' => 'midtrans', 'status' => $response->status()]);
            throw new RuntimeException('Gagal membuat tautan pembayaran Midtrans.');
        }

        $invoice->forceFill([
            'checkout_url' => (string) $body['redirect_url'],
            'payment_reference' => $body['token'] ?? null,
        ])->save();
    }

    private function attachXenditCheckout(StoreInvoice $invoice, Store $store, string $planName, ?string $payerEmail): void
    {
        $secretKey = trim((string) config('services.billing.xendit.secret_key'));
        if ($secretKey === '') {
            $invoice->delete();
            throw new RuntimeException('XENDIT_SECRET_KEY belum dikonfigurasi.');
        }

        try {
            $response = Http::timeout(10)
                ->withBasicAuth($secretKey, '')
                ->acceptJson()
                ->post('https://api.xendit.co/v2/invoices', array_filter([
                    'external_id' => $invoice->invoice_number,
                    'amount' => $invoice->amount,
                    'currency' => 'IDR',
                    'payer_email' => $payerEmail,
                    'description' => 'Paket '.$planName.' — '.$store->name,
                    'success_redirect_url' => url('/admin?tab=langganan'),
                    'failure_redirect_url' => url('/admin?tab=langganan'),
                ]));
        } catch (Throwable $e) {
            $invoice->delete();
            EventLogger::fail('billing.gateway_failed', ['gateway' => 'xendit', 'error' => $e->getMessage()]);
            throw new RuntimeException('Tidak dapat terhubung ke gateway pembayaran Xendit.');
        }

        $body = $response->json();
        if (! $response->successful() || empty($body['invoice_url'])) {
            $invoice->delete();
            EventLogger::fail('billing.gateway_failed', ['gateway' => 'xendit', 'status' => $response->status()]);
            throw new RuntimeException('Gagal membuat tautan pembayaran Xendit.');
        }

        $invoice->forceFill([
            'checkout_url' => (string) $body['invoice_url'],
            'payment_reference' => $body['id'] ?? null,
        ])->save();
    }
}
