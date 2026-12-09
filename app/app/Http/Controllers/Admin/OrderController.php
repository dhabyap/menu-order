<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\EventLogger;
use App\Support\ActiveStore;
use App\Support\OrderStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lets the store owner process incoming customer orders.
 */
class OrderController extends Controller
{
    public function __construct(private readonly ActiveStore $activeStore) {}

    /**
     * Lightweight polling payload for the dashboard.
     */
    public function index()
    {
        $orders = DB::table('orders')->where('store_id', $this->activeStore->id());

        $recent = (clone $orders)
            ->latest()
            ->limit(5)
            ->get(['id', 'code', 'customer_name', 'phone', 'total', 'status', 'created_at'])
            ->map(fn ($order) => [
                'id' => (int) $order->id,
                'code' => $order->code,
                'customer_name' => $order->customer_name,
                'phone' => $order->phone,
                'total' => (int) $order->total,
                'status' => $order->status,
                'status_label' => OrderStatus::label($order->status),
                'created_at' => $order->created_at,
            ])
            ->values()
            ->all();

        return response()->json([
            'count' => (clone $orders)->count(),
            'latest_id' => (clone $orders)->max('id'),
            'revenue' => (clone $orders)->where('status', '!=', OrderStatus::CANCELLED)->sum('total'),
            'orders' => $recent,
        ]);
    }

    /**
     * Render the paginated, filtered order rows for the dashboard.
     */
    public function table(Request $request)
    {
        $query = DB::table('orders')->where('store_id', $this->activeStore->id());

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($from = $request->query('from')) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $orders = $query->latest()->paginate(20)->withQueryString();

        return response()->view('admin.partials.orders-rows', [
            'orders' => $orders,
        ]);
    }

    /**
     * Full detail of one order for the dashboard dialog.
     */
    public function show(int $id)
    {
        $order = DB::table('orders')
            ->where('id', $id)
            ->where('store_id', $this->activeStore->id())
            ->first();

        abort_unless($order, 404);

        $items = is_string($order->items) ? json_decode($order->items, true) : $order->items;

        return response()->json([
            'id' => (int) $order->id,
            'code' => $order->code,
            'customer_name' => $order->customer_name,
            'phone' => $order->phone,
            'address' => $order->address,
            'service' => $order->service,
            'note' => $order->note,
            'subtotal' => (int) $order->subtotal,
            'service_fee' => (int) $order->service_fee,
            'total' => (int) $order->total,
            'status' => $order->status,
            'status_label' => OrderStatus::label($order->status),
            'items' => is_array($items) ? $items : [],
            'created_at' => $order->created_at,
            'updated_at' => $order->updated_at,
        ]);
    }

    /**
     * Move an order to a new processing status.
     */
    public function update(Request $request, int $id)
    {
        $storeId = $this->activeStore->id();

        $order = DB::table('orders')->where('id', $id)->where('store_id', $storeId)->first();
        abort_unless($order, 404);

        $oldStatus = $order->status;

        $rules = [
            'status' => ['required', Rule::in(array_keys(OrderStatus::labels()))],
        ];

        // If cancelling, a brief reason is mandatory.
        if ($request->input('status') === OrderStatus::CANCELLED) {
            $rules['cancel_reason'] = ['required', 'string', 'min:'.OrderStatus::CANCEL_REASON_MIN];
        }

        $data = $request->validate($rules);

        $newStatus = $data['status'];

        // Reject illegal transitions (e.g. completed → pending).
        if (! OrderStatus::canTransition($oldStatus, $newStatus)) {
            return response()->json([
                'message' => "Tidak bisa mengubah status dari '".OrderStatus::label($oldStatus).
                            "' ke '".OrderStatus::label($newStatus)."'.",
            ], 422);
        }

        $update = [
            'status' => $newStatus,
            'status_reason' => $newStatus === OrderStatus::CANCELLED ? trim($data['cancel_reason']) : null,
            'status_changed_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('orders')->where('id', $id)->update($update);

        EventLogger::success('order.status_changed', [
            'subject_type' => 'order',
            'subject_id' => $id,
            'from' => $oldStatus,
            'to' => $newStatus,
            'reason' => $update['status_reason'],
            'actor' => auth()->check() ? auth()->user()->email : null,
        ]);

        return response()->json([
            'id' => $id,
            'status' => $newStatus,
            'label' => OrderStatus::label($newStatus),
        ]);
    }

    /**
     * Export all orders to a downloadable CSV file.
     */
    public function export()
    {
        $orders = DB::table('orders')
            ->where('store_id', $this->activeStore->id())
            ->latest()
            ->get();

        $filename = 'pesanan-'.now()->format('Y-m-d').'.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $callback = function () use ($orders) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\u{FEFF}");
            fputcsv($out, ['Kode', 'Nama', 'Telepon', 'Alamat', 'Layanan', 'Total', 'Status', 'Tanggal']);

            foreach ($orders as $order) {
                fputcsv($out, [
                    $this->escapeCsvValue($order->code),
                    $this->escapeCsvValue($order->customer_name),
                    $this->escapeCsvValue($order->phone),
                    $this->escapeCsvValue($order->address ?? ''),
                    $this->escapeCsvValue($order->service),
                    (int) $order->total,
                    OrderStatus::label($order->status),
                    $order->created_at,
                ]);
            }

            fclose($out);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Prevent CSV formula injection by escaping values starting with =, +, -, @
     */
    private function escapeCsvValue(mixed $value): string
    {
        $string = (string) $value;
        $first = $string[0] ?? '';
        if (in_array($first, ['=', '+', '-', '@'], true)) {
            return "'".$string;
        }

        return $string;
    }
}
