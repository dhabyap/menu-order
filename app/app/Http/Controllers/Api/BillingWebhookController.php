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
        $rawBody = $request->getContent();
        $signature = $request->header('X-Billing-Signature');

        if (! $this->billing->verifyWebhookSignature($rawBody, $signature)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        $data = $request->validate([
            'invoice_number' => ['required', 'string', 'max:40'],
            'status' => ['required', 'in:paid,expired,failed'],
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
            default => $this->billing->markExpiredOrFailed($invoice, $data['status']),
        };

        return response()->json([
            'invoice_number' => $updated->invoice_number,
            'status' => $updated->status,
        ]);
    }
}
