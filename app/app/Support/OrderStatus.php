<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Single source of truth for customer order statuses.
 */
class OrderStatus
{
    public const PENDING = 'pending';

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    /**
     * Allowed status values mapped to their Indonesian labels.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::PENDING => 'Menunggu',
            self::PROCESSING => 'Diproses',
            self::COMPLETED => 'Selesai',
            self::CANCELLED => 'Dibatalkan',
        ];
    }

    /**
     * Ordered statuses used by the customer tracking timeline.
     *
     * @return array<int, string>
     */
    public static function flow(): array
    {
        return [self::PENDING, self::PROCESSING, self::COMPLETED];
    }

    /**
     * Human label for a stored status value.
     */
    public static function label(string $status): string
    {
        return self::labels()[$status] ?? ucfirst($status);
    }

    /**
     * Valid state transitions.
     * Each key maps to the list of statuses it may move to.
     *
     * @var array<string, array<int, string>>
     */
    public const TRANSITIONS = [
        self::PENDING => [self::PROCESSING, self::CANCELLED],
        self::PROCESSING => [self::COMPLETED, self::CANCELLED],
        self::COMPLETED => [],
        self::CANCELLED => [],
    ];

    /**
     * The usual next step, as offered by the dashboard's buttons.
     *
     * @var array<string, array{status: string, action: string}>
     */
    public const NEXT = [
        self::PENDING => ['status' => self::PROCESSING, 'action' => 'Proses'],
        self::PROCESSING => ['status' => self::COMPLETED, 'action' => 'Selesaikan'],
    ];

    /**
     * One line with the ordered items, from the stored JSON.
     */
    public static function itemsSummary(mixed $items): string
    {
        $items = is_string($items) ? json_decode($items, true) : $items;

        return collect(is_array($items) ? $items : [])
            ->map(fn ($item) => ($item['quantity'] ?? 1).'× '.($item['name'] ?? 'Menu'))
            ->implode(', ') ?: '—';
    }

    /**
     * Short local time: "Hari ini 10.24", "Kemarin 21.05" or "3 Des 10.24".
     */
    public static function time(mixed $value): string
    {
        if (! $value) {
            return '—';
        }

        $time = Carbon::parse($value)->locale('id');
        $day = match (true) {
            $time->isToday() => 'Hari ini',
            $time->isYesterday() => 'Kemarin',
            default => $time->translatedFormat($time->isCurrentYear() ? 'j M' : 'j M Y'),
        };

        return $day.' '.$time->format('H.i');
    }

    /**
     * Check whether one status may legally move to another.
     */
    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Reason required when cancelling (minimum length).
     */
    public const CANCEL_REASON_MIN = 10;
}
