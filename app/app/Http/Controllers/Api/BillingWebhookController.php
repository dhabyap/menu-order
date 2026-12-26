<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StoreInvoice;
use App\Services\BillingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives signed payment gateway callbacks for store subscription invoices.
 */
class BillingWebhookController extends Controller
{
    public function __construct(private readonly BillingService $billing) {}

    public function __invoke(Request $request): JsonResponse
    {
        if ($request->has('signature_key') && $request->has('order_id')) {
            return $this->handleMidtrans($request);
        }

        if ($request->hasHeader('X-CALLBACK-TOKEN')) {
            return $this->handleXendit($request);
        }

        return $this->handleSignedWebhook($request);
    }

    private function handleMidtrans(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_id' => ['required', 'string', 'max:60'],
            'status_code' => ['required', 'string', 'max:10'],
            'gross_amount' => ['required', 'string', 'max:30'],
            'signature_key' => ['required', 'string', 'max:256'],
            'transaction_status' => ['required', 'string', 'max:40'],
            'fraud_status' => ['nullable', 'string', 'max:40'],
            'payment_type' => ['nullable', 'string', 'max:40'],
            'transaction_id' => ['nullable', 'string', 'max:120'],
        ]);

        if (! $this->billing->verifyMidtransSignature(
            $data['order_id'],
            $data['status_code'],
            $data['gross_amount'],
            $data['signature_key'],
        )) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $invoice = StoreInvoice::where('invoice_number', $data['order_id'])->first();
        if (! $invoice) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        $txStatus = strtolower($data['transaction_status']);
        $fraudStatus = strtolower((string) ($data['fraud_status'] ?? 'accept'));

        if ($txStatus === 'settlement' || ($txStatus === 'capture' && $fraudStatus === 'accept')) {
            $updated = $this->billing->markPaid(
                $invoice,
                $data['payment_type'] ?? ($invoice->payment_method ?: 'qris'),
                $data['transaction_id'] ?? $data['order_id'],
            );

            return $this->invoiceResponse($updated);
        }

        if ($txStatus === 'pending' || ($txStatus === 'capture' && $fraudStatus === 'challenge')) {
            return $this->invoiceResponse($invoice);
        }

        $targetStatus = $txStatus === 'expire' ? 'expired' : 'failed';
        $updated = $this->billing->markExpiredOrFailed($invoice, $targetStatus);

        return $this->invoiceResponse($updated);
    }

    private function handleXendit(Request $request): JsonResponse
    {
        if (! $this->billing->verifyXenditToken($request->header('X-CALLBACK-TOKEN'))) {
            return response()->json(['message' => 'Invalid callback token.'], 401);
        }

        $data = $request->validate([
            'external_id' => ['required', 'string', 'max:60'],
            'status' => ['required', 'string', 'max:40'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'id' => ['nullable', 'string', 'max:120'],
        ]);

        $invoice = StoreInvoice::where('invoice_number', $data['external_id'])->first();
        if (! $invoice) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        $status = strtoupper($data['status']);

        if (in_array($status, ['PAID', 'SETTLED'], true)) {
            $updated = $this->billing->markPaid(
                $invoice,
                strtolower((string) ($data['payment_method'] ?? ($invoice->payment_method ?: 'qris'))),
                $data['id'] ?? $data['external_id'],
            );

            return $this->invoiceResponse($updated);
        }

        if ($status === 'PENDING') {
            return $this->invoiceResponse($invoice);
        }

        $targetStatus = $status === 'EXPIRED' ? 'expired' : 'failed';
        $updated = $this->billing->markExpiredOrFailed($invoice, $targetStatus);

        return $this->invoiceResponse($updated);
    }

    private function handleSignedWebhook(Request $request): JsonResponse
    {
        $rawBody = $request->getContent();
        $signature = $request->header('X-Billing-Signature');

        if (! $this->billing->verifyWebhookSignature($rawBody, $signature)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $data = $request->validate([
            'invoice_number' => ['required', 'string', 'max:40'],
            'status' => ['required', 'in:paid,expired,failed,pending'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
        ]);

        $invoice = StoreInvoice::where('invoice_number', $data['invoice_number'])->first();
        if (! $invoice) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        $updated = match ($data['status']) {
            'paid' => $this->billing->markPaid(
                $invoice,
                $data['payment_method'] ?? ($invoice->payment_method ?: 'qris'),
                $data['payment_reference'] ?? null,
            ),
            'pending' => $invoice,
            default => $this->billing->markExpiredOrFailed($invoice, $data['status']),
        };

        return $this->invoiceResponse($updated);
    }

    private function invoiceResponse(StoreInvoice $invoice): JsonResponse
    {
        return response()->json([
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status,
        ]);
    }
}
