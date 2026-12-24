<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Support\CurrentStore;
use App\Support\OrderStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Everything the dashboard's first tab shows about the current store.
 *
 * Order values leave out cancelled orders everywhere, so the figures, the
 * chart and the best sellers always agree with each other.
 */
class StoreOverview
{
    public const CHART_DAYS = 14;

    private const QUEUE_SIZE = 6;

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $today = Carbon::today();
        $counts = $this->statusCounts();

        $recent = CurrentStore::table('orders')
            ->where('status', '!=', OrderStatus::CANCELLED)
            ->where('created_at', '>=', $today->copy()->subDays(29))
            ->get(['total', 'items', 'created_at']);

        $byDay = $recent->groupBy(fn ($order) => substr((string) $order->created_at, 0, 10));
        $sumDays = fn (int $from, int $to) => collect(range($from, $to))
            ->sum(fn ($ago) => (int) ($byDay->get($today->copy()->subDays($ago)->toDateString())?->sum('total') ?? 0));

        $days = collect(range(self::CHART_DAYS - 1, 0))->map(function ($ago) use ($today, $byDay) {
            $date = $today->copy()->subDays($ago)->locale('id');
            $orders = $byDay->get($date->toDateString());

            return [
                'label' => $date->translatedFormat('l, j F'),
                'short' => $date->translatedFormat('j M'),
                'value' => (int) ($orders?->sum('total') ?? 0),
                'orders' => $orders?->count() ?? 0,
            ];
        });

        $products = CurrentStore::table('products')->get(['id', 'name', 'image_path', 'available'])->keyBy('id');

        return [
            'counts' => $counts,
            'queue' => CurrentStore::table('orders')
                ->whereIn('status', [OrderStatus::PENDING, OrderStatus::PROCESSING])
                ->latest()->limit(self::QUEUE_SIZE)->get(),
            'today' => ['value' => $days->last()['value'], 'orders' => $days->last()['orders']],
            'week' => ['value' => $sumDays(0, 6), 'previous' => $sumDays(7, 13)],
            'average' => $recent->isEmpty() ? null : (int) round($recent->avg('total')),
            'days' => $days,
            'axis' => self::axisMax($days->max('value')),
            'best' => $this->bestSellers($recent, $products),
            'available' => $products->where('available', 1)->count(),
            'soldOut' => $products->where('available', 0)->count(),
            'missing' => $this->missingSetup($products),
            'activity' => ActivityLog::where('store_id', CurrentStore::id())->latest('created_at')->limit(5)->get(),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function statusCounts(): array
    {
        $found = CurrentStore::table('orders')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(OrderStatus::labels())->map(fn ($label, $status) => (int) ($found[$status] ?? 0))->all();
    }

    /**
     * The next 1, 2 or 5 times a power of ten, so the axis has round labels.
     */
    public static function axisMax(int $value): int
    {
        if ($value <= 0) {
            return 0;
        }

        $power = 10 ** (int) floor(log10($value));
        foreach ([1, 2, 4, 5, 10] as $step) {
            if ($value <= $step * $power) {
                return (int) ($step * $power);
            }
        }

        return (int) (10 * $power);
    }

    private function bestSellers(Collection $orders, Collection $products): Collection
    {
        $sold = [];
        foreach ($orders as $order) {
            foreach (json_decode((string) $order->items, true) ?: [] as $item) {
                $id = $item['product_id'] ?? null;
                $name = $products->get($id)?->name ?? $item['name'] ?? null;
                if ($name === null) {
                    continue;
                }
                $sold[$name] ??= ['name' => $name, 'quantity' => 0, 'image' => null];
                $sold[$name]['quantity'] += (int) ($item['quantity'] ?? 1);
                if ($path = $products->get($id)?->image_path) {
                    $sold[$name]['image'] = Storage::disk('public')->url($path);
                }
            }
        }

        return collect($sold)->sortByDesc('quantity')->take(5)->values();
    }

    /**
     * What a new store still needs before it can sell properly.
     *
     * @return array<int, array{tab: string, text: string}>
     */
    private function missingSetup(Collection $products): array
    {
        $settings = CurrentStore::settings();

        return array_values(array_filter([
            app(WhatsAppLinkService::class)->number() === '' ? ['tab' => 'pengaturan', 'text' => 'Isi nomor WhatsApp penerima pesanan'] : null,
            $products->isEmpty() ? ['tab' => 'menu', 'text' => 'Tambahkan menu pertama'] : null,
            empty($settings['logo_path']) ? ['tab' => 'pengaturan', 'text' => 'Pasang logo toko'] : null,
        ]));
    }
}
