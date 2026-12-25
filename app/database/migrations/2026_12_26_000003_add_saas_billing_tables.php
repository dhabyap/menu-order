<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stores')) {
            Schema::table('stores', function (Blueprint $table) {
                if (! Schema::hasColumn('stores', 'plan')) {
                    $table->string('plan', 30)->default('starter')->after('show_on_landing');
                }
                if (! Schema::hasColumn('stores', 'trial_ends_at')) {
                    $table->timestamp('trial_ends_at')->nullable()->after('plan');
                }
                if (! Schema::hasColumn('stores', 'subscription_ends_at')) {
                    $table->timestamp('subscription_ends_at')->nullable()->after('trial_ends_at');
                }
            });

            DB::table('stores')
                ->whereNull('trial_ends_at')
                ->whereNull('subscription_ends_at')
                ->update(['trial_ends_at' => now()->addDays((int) config('platform.trial_days', 14))]);
        }

        if (! Schema::hasTable('store_subscriptions')) {
            Schema::create('store_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('store_id')->index();
                $table->string('plan', 30);
                $table->string('status', 20)->default('active')->index();
                $table->timestamp('starts_at');
                $table->timestamp('ends_at')->nullable();
                $table->timestamp('canceled_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('store_invoices')) {
            Schema::create('store_invoices', function (Blueprint $table) {
                $table->id();
                $table->string('invoice_number', 40)->unique();
                $table->unsignedBigInteger('store_id')->index();
                $table->string('plan', 30);
                $table->unsignedInteger('amount');
                $table->string('status', 20)->default('pending')->index();
                $table->string('payment_method', 40)->nullable();
                $table->string('payment_reference', 120)->nullable();
                $table->string('checkout_url', 500)->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('expires_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('store_invoices');
        Schema::dropIfExists('store_subscriptions');

        if (Schema::hasTable('stores')) {
            Schema::table('stores', function (Blueprint $table) {
                foreach (['subscription_ends_at', 'trial_ends_at', 'plan'] as $col) {
                    if (Schema::hasColumn('stores', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
