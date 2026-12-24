<?php

namespace Tests\Feature\Unit;

use App\Support\StoreHours;
use Carbon\Carbon;
use Tests\TestCase;

class StoreHoursTest extends TestCase
{
    /**
     * Assert isOpen() matches the expected boolean for a given clock time.
     */
    private function assertOpen(bool $expected, string $open, string $close, int $hour, int $minute = 0): void
    {
        $hours = StoreHours::fromSettings(['open_time' => $open, 'close_time' => $close]);
        $now = Carbon::create(2026, 1, 1, $hour, $minute, 0, 'Asia/Jakarta');
        $this->assertSame(
            $expected,
            $hours->isOpen($now),
            "Expected isOpen({$open}-{$close} at {$hour}:{$minute}) to be ".($expected ? 'true' : 'false'),
        );
    }

    public function test_normal_hours_open_during_operating_window(): void
    {
        // 08:00–21:00
        $this->assertOpen(true, '08:00', '21:00', 8, 0);   // on open border → open
        $this->assertOpen(true, '08:00', '21:00', 10, 0); // mid-day → open
        $this->assertOpen(false, '08:00', '21:00', 7, 59); // before open
        $this->assertOpen(false, '08:00', '21:00', 21, 0); // at closing border → closed (strict <)
        $this->assertOpen(false, '08:00', '21:00', 22, 0); // after close
    }

    public function test_overnight_hours_wrap_midnight(): void
    {
        // 20:00–02:00 (next day)
        $this->assertOpen(true, '20:00', '02:00', 20, 0);  // exactly at open
        $this->assertOpen(true, '20:00', '02:00', 22, 0);  // 22:00 — still open
        $this->assertOpen(true, '20:00', '02:00', 23, 30); // 23:30
        $this->assertOpen(true, '20:00', '02:00', 1, 0);   // 01:00 next morning
        $this->assertOpen(false, '20:00', '02:00', 2, 0);  // exactly at close → closed
        $this->assertOpen(false, '20:00', '02:00', 3, 0);  // 03:00 — before next open
        $this->assertOpen(false, '20:00', '02:00', 19, 0); // before open
    }

    public function test_equal_open_and_close_means_closed_all_day(): void
    {
        $hours = StoreHours::fromSettings(['open_time' => '09:00', 'close_time' => '09:00']);
        $this->assertTrue($hours->isClosedAllDay());

        $now = Carbon::create(2026, 1, 1, 12, 0, 0, 'Asia/Jakarta');
        $this->assertFalse($hours->isOpen($now));
    }

    public function test_null_hours_means_always_open(): void
    {
        $hours = StoreHours::fromSettings([]);
        $this->assertTrue($hours->isAlwaysOpen());

        $now = Carbon::create(2026, 1, 1, 3, 0, 0, 'Asia/Jakarta');
        $this->assertTrue($hours->isOpen($now));
    }

    public function test_label_returns_correct_text(): void
    {
        $hours = StoreHours::fromSettings(['open_time' => '08:00', 'close_time' => '21:00']);

        // Open
        $now = Carbon::create(2026, 1, 1, 10, 0, 0, 'Asia/Jakarta');
        $this->assertSame('Buka sampai 21:00', $hours->label($now));

        // Closed
        $now = Carbon::create(2026, 1, 1, 22, 0, 0, 'Asia/Jakarta');
        $this->assertSame('Tutup · Buka besok 08:00', $hours->label($now));

        // Overnight — 23:00 is open
        $overnight = StoreHours::fromSettings(['open_time' => '20:00', 'close_time' => '02:00']);
        $now = Carbon::create(2026, 1, 1, 23, 0, 0, 'Asia/Jakarta');
        $this->assertSame('Buka sampai 02:00', $overnight->label($now));
    }

    public function test_to_array_includes_timezone(): void
    {
        $this->travelTo(Carbon::create(2026, 1, 1, 13, 30, 0, 'Asia/Jakarta'));
        $hours = StoreHours::fromSettings(['open_time' => '08:00', 'close_time' => '21:00']);
        $arr = $hours->toArray();

        $this->assertArrayHasKey('timezone', $arr);
        $this->assertSame('Asia/Jakarta', $arr['timezone']);
        $this->assertTrue($arr['is_open']);
    }

    public function test_to_array_respects_explicit_now_parameter(): void
    {
        $hours = StoreHours::fromSettings(['open_time' => '08:00', 'close_time' => '21:00']);

        // 03:00 is outside the 08:00-21:00 window
        $midnight = Carbon::create(2026, 1, 1, 3, 0, 0, 'Asia/Jakarta');
        $arr = $hours->toArray($midnight);

        $this->assertFalse($arr['is_open']);
    }
}
