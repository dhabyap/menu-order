<?php

namespace App\Services;

use App\Support\StoreContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Issues and verifies the one-time code that gates the "lihat pesanan saya"
 * lookup. The code lives only in the cache, is tied to one phone number, and
 * is destroyed after a small number of wrong guesses.
 *
 * The phone number is hashed into the cache key so customer phone numbers do
 * not show up in cache dumps or logs.
 */
class OtpService
{
    private const OTP_LENGTH = 6;

    private const OTP_TTL_MINUTES = 10;

    /** How many wrong codes are tolerated before the code is burned. */
    private const MAX_VERIFY_ATTEMPTS = 3;

    /** Minimum delay between two codes for the same phone number. */
    private const RESEND_COOLDOWN_SECONDS = 60;

    /** Hard cap so one phone number cannot be used as an SMS/WA cannon. */
    private const MAX_ISSUES_PER_HOUR = 5;

    /**
     * Create a fresh code for the phone number and queue its delivery.
     *
     * Returns null when the caller is asking too often and should be told to
     * wait instead of being handed another code.
     */
    public function generate(string $phone): ?string
    {
        $key = $this->key($phone);

        if (Cache::has("{$key}:cooldown")) {
            return null;
        }

        $issued = (int) Cache::get("{$key}:issued", 0);

        if ($issued >= self::MAX_ISSUES_PER_HOUR) {
            return null;
        }

        $code = str_pad(
            (string) random_int(0, (10 ** self::OTP_LENGTH) - 1),
            self::OTP_LENGTH,
            '0',
            STR_PAD_LEFT,
        );

        $ttl = now()->addMinutes(self::OTP_TTL_MINUTES);

        Cache::put($key, $code, $ttl);
        Cache::put("{$key}:attempts", 0, $ttl);
        Cache::put("{$key}:cooldown", true, now()->addSeconds(self::RESEND_COOLDOWN_SECONDS));
        Cache::put("{$key}:issued", $issued + 1, now()->addHour());

        $this->deliver($phone, $code);

        return $code;
    }

    /**
     * Check a submitted code. A correct code is consumed so it cannot be
     * replayed; after too many wrong guesses the code is thrown away.
     */
    public function verify(string $phone, string $code): bool
    {
        $key = $this->key($phone);
        $stored = Cache::get($key);

        if (! is_string($stored) || $stored === '') {
            return false;
        }

        if (hash_equals($stored, $code)) {
            $this->forget($key);

            return true;
        }

        $attempts = ((int) Cache::get("{$key}:attempts", 0)) + 1;

        if ($attempts >= self::MAX_VERIFY_ATTEMPTS) {
            $this->forget($key);

            return false;
        }

        Cache::put("{$key}:attempts", $attempts, now()->addMinutes(self::OTP_TTL_MINUTES));

        return false;
    }

    public function hasValidOtp(string $phone): bool
    {
        return Cache::has($this->key($phone));
    }

    /**
     * Hand the code to the customer.
     *
     * Delivery is intentionally not wired to a provider yet: in development the
     * code is logged, and in production it is reported loudly instead of
     * failing silently, because without delivery nobody can use the lookup.
     */
    private function deliver(string $phone, string $code): void
    {
        if (app()->environment('local', 'testing')) {
            Log::info('OTP generated (dev only)', [
                'phone' => $this->maskPhone($phone),
                'code' => $code,
            ]);

            return;
        }

        // TODO(TASK-04 follow-up): kirim lewat WhatsApp Business API / SMS gateway.
        Log::warning('OTP delivery is not configured; the customer cannot receive a code.', [
            'phone' => $this->maskPhone($phone),
        ]);
    }

    private function forget(string $key): void
    {
        Cache::forget($key);
        Cache::forget("{$key}:attempts");
        Cache::forget("{$key}:cooldown");
    }

    private function maskPhone(string $phone): string
    {
        return strlen($phone) > 4
            ? substr($phone, 0, 4).'****'.substr($phone, -2)
            : '****';
    }

    /**
     * OTP keys are namespaced per store: one store's cooldown or burned code
     * must never affect a customer looking up an order in another store.
     */
    private function key(string $phone): string
    {
        return 'otp:store'.StoreContext::current().':'.hash('sha256', $phone);
    }
}
