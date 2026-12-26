<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreInvoice;
use App\Services\BillingService;
use App\Services\PlanService;
use App\Support\CurrentStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Store-side subscription upgrade, invoice creation, and demo payment settlement.
 */
class BillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly PlanService $plans,
    ) {}

    public function checkout(Request $request): RedirectResponse
    {
        $paidPlanIds = collect($this->plans->all())
            ->where('price', '>', 0)
            ->pluck('id')
            ->all();

        $data = $request->validate([
            'plan' => ['required', Rule::in($paidPlanIds)],
            'payment_method' => ['nullable', Rule::in(['qris', 'va_bca', 'va_mandiri'])],
        ]);

        $store = CurrentStore::get();

        try {
            $invoice = $this->billing->createInvoice(
                $store,
                $data['plan'],
                $data['payment_method'] ?? 'qris',
                $request->user('admin')?->email,
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['plan' => $e->getMessage()]);
        }

        return redirect('/admin?tab=langganan')->with(
            'success',
            "Tagihan {$invoice->invoice_number} dibuat. Selesaikan pembayaran Rp".number_format($invoice->amount, 0, ',', '.').'.',
        );
    }

    public function confirmDemo(StoreInvoice $invoice): RedirectResponse
    {
        abort_unless(app()->environment('local', 'testing'), 403);
        abort_unless((int) $invoice->store_id === CurrentStore::id(), 404);

        $this->billing->markPaid($invoice, $invoice->payment_method ?: 'qris', 'DEMO-PAID');

        return redirect('/admin?tab=langganan')->with(
            'success',
            "Pembayaran {$invoice->invoice_number} berhasil! Paket {$invoice->plan} sudah aktif.",
        );
    }
}
