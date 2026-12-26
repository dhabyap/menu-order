<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends WhatsApp OTP messages via an external HTTP gateway when configured.
 */
class OtpDeliveryService
{
    public function send(string $phone, string $code, ?string $storeName = null): bool
    {
        $endpoint = trim((string) config('services.whatsapp_otp.endpoint'));
        if ($endpoint === '') {
            if (! app()->environment('local', 'testing')) {
                EventLogger::warning('order.lookup.otp_delivery_unconfigured', [
                    'phone_masked' => substr($phone, 0, 4).'***',
                ]);
            }

            return app()->environment('local', 'testing');
        }

        $normalized = $this->toInternational($phone);
        $label = $storeName ?: config('platform.name');
        $message = "Kode OTP {$label}: {$code} (berlaku 5 menit). Jangan bagikan kode ini kepada siapa pun.";

        try {
            $req = Http::timeout(5)->acceptJson();
            $token = trim((string) config('services.whatsapp_otp.token'));
            if ($token !== '') {
                $req = $req->withToken($token);
            }

            $response = $req->post($endpoint, [
                'phone' => $normalized,
                'code' => $code,
                'message' => $message,
            ]);

            if (! $response->successful()) {
                EventLogger::fail('order.lookup.otp_delivery_failed', [
                    'status' => $response->status(),
                ]);

                return false;
            }

            return true;
        } catch (Throwable $e) {
            EventLogger::fail('order.lookup.otp_delivery_failed', [
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function toInternational(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }
}
