<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreInvoice;
use App\Models\StoreSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Handles SaaS subscription invoices, payment settlement, and webhooks.
 */
class BillingService
{
    public function __construct(private readonly PlanService $plans) {}

    public function createInvoice(Store $store, string $planId, string $paymentMethod = 'qris'): StoreInvoice
    {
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

        EventLogger::success('billing.invoice_created', [
            'subject_type' => 'store_invoice',
            'subject_id' => $invoice->id,
            'store_id' => $store->id,
            'plan' => $plan['id'],
            'amount' => $amount,
        ]);

        return $invoice;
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
                'payment_reference' => $reference ?: 'PAY-'.Str::upper(Str::random(8)),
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
}
