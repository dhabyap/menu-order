<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Verifies environment, database, storage, mail, billing gateway, and OTP integration readiness.
 */
class CheckSaasReadiness extends Command
{
    protected $signature = 'saas:check {--strict : Fail when warnings are present (recommended before production deploy)}';

    protected $description = 'Verify WarungLink SaaS environment, billing gateway, storage, and integration readiness';

    public function handle(): int
    {
        $failures = 0;
        $warnings = 0;

        $record = function (string $label, string $status, string $detail) use (&$failures, &$warnings): void {
            if ($status === 'FAIL') {
                $failures++;
                $this->components->twoColumnDetail($label, "<fg=red>FAIL</> · {$detail}");

                return;
            }

            if ($status === 'WARN') {
                $warnings++;
                $this->components->twoColumnDetail($label, "<fg=yellow>WARN</> · {$detail}");

                return;
            }

            $this->components->twoColumnDetail($label, "<fg=green>OK</> · {$detail}");
        };

        $this->newLine();
        $this->components->info('WarungLink SaaS Readiness Check');

        // 1. APP_KEY
        $appKey = (string) config('app.key');
        if ($appKey !== '') {
            $record('APP_KEY', 'OK', 'Configured');
        } else {
            $record('APP_KEY', 'FAIL', 'Missing. Run php artisan key:generate');
        }

        // 2. Database connection & pending migrations
        try {
            DB::connection()->getPdo();
            $driver = DB::connection()->getDriverName();
            $record('Database', 'OK', "Connected ({$driver})");

            $migrator = app('migrator');
            if ($migrator instanceof Migrator) {
                $ran = $migrator->getRepository()->repositoryExists()
                    ? $migrator->getRepository()->getRan()
                    : [];
                $files = array_keys($migrator->getMigrationFiles($migrator->paths()));
                $pending = array_diff($files, $ran);

                if (count($pending) === 0) {
                    $record('Migrations', 'OK', 'All migrations applied');
                } else {
                    $record('Migrations', 'FAIL', count($pending).' pending migration(s). Run php artisan migrate');
                }
            }
        } catch (Throwable $e) {
            $record('Database', 'FAIL', $e->getMessage());
        }

        // 3. Storage symlink
        if (file_exists(public_path('storage'))) {
            $record('Storage link', 'OK', 'public/storage exists');
        } else {
            $record('Storage link', 'WARN', 'Missing public/storage. Run php artisan storage:link');
        }

        // 4. Mailer
        $mailer = (string) config('mail.default', 'log');
        if (in_array($mailer, ['log', 'array'], true)) {
            $record('MAIL_MAILER', 'WARN', "Using '{$mailer}' (emails are not delivered externally)");
        } else {
            $record('MAIL_MAILER', 'OK', $mailer);
        }

        // 5. Billing gateway
        $gateway = strtolower((string) config('services.billing.gateway', 'demo'));
        $sandbox = config('services.billing.sandbox', true) ? 'sandbox' : 'production';

        if ($gateway === 'demo') {
            $webhookSecret = (string) config('platform.billing_webhook_secret', '');
            $record('BILLING_GATEWAY', 'WARN', 'Using demo gateway (no real payment links)');
            if ($webhookSecret === '') {
                $record('BILLING_WEBHOOK_SECRET', 'WARN', 'Empty (signed webhook verification disabled)');
            } else {
                $record('BILLING_WEBHOOK_SECRET', 'OK', 'Configured');
            }
        } elseif ($gateway === 'midtrans') {
            $serverKey = (string) config('services.billing.midtrans.server_key', '');
            $clientKey = (string) config('services.billing.midtrans.client_key', '');

            if ($serverKey !== '' && $clientKey !== '') {
                $record('BILLING_GATEWAY', 'OK', "midtrans ({$sandbox})");
            } else {
                $record('BILLING_GATEWAY', 'FAIL', 'Midtrans requires MIDTRANS_SERVER_KEY and MIDTRANS_CLIENT_KEY');
            }
        } elseif ($gateway === 'xendit') {
            $secretKey = (string) config('services.billing.xendit.secret_key', '');
            $callbackToken = (string) config('services.billing.xendit.callback_token', '');

            if ($secretKey !== '' && $callbackToken !== '') {
                $record('BILLING_GATEWAY', 'OK', "xendit ({$sandbox})");
            } else {
                $record('BILLING_GATEWAY', 'FAIL', 'Xendit requires XENDIT_SECRET_KEY and XENDIT_CALLBACK_TOKEN');
            }
        } else {
            $record('BILLING_GATEWAY', 'FAIL', "Unsupported gateway '{$gateway}'");
        }

        // 6. WhatsApp OTP / Order lookup
        $orderLookup = (bool) config('store.order_lookup', false);
        $otpEndpoint = (string) config('services.whatsapp_otp.endpoint', '');
        if ($orderLookup) {
            if ($otpEndpoint !== '') {
                $record('WHATSAPP_OTP_ENDPOINT', 'OK', 'Order lookup enabled & endpoint configured');
            } else {
                $record('WHATSAPP_OTP_ENDPOINT', 'FAIL', 'ORDER_LOOKUP_ENABLED=true requires WHATSAPP_OTP_ENDPOINT');
            }
        } else {
            $record('ORDER_LOOKUP_ENABLED', 'OK', 'Disabled (safe until WhatsApp OTP provider is connected)');
        }

        $this->newLine();
        $strict = (bool) $this->option('strict');

        if ($failures > 0 || ($strict && $warnings > 0)) {
            $this->components->error("Readiness check failed ({$failures} failure(s), {$warnings} warning(s)).");

            return self::FAILURE;
        }

        $this->components->info("Readiness check passed ({$warnings} warning(s)).");

        return self::SUCCESS;
    }
}
