<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A shop owner's own Stripe account, for card and PromptPay payments that confirm themselves. Keys are stored encrypted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_settings', function (Blueprint $table): void {
            $table->boolean('stripe_enabled')->default(false)->after('promptpay_name');
            $table->text('stripe_secret_key')->nullable()->after('stripe_enabled');
            $table->text('stripe_webhook_secret')->nullable()->after('stripe_secret_key');
        });
        Schema::table('order_payments', function (Blueprint $table): void {
            $table->index('provider_ref');
        });
    }

    public function down(): void
    {
        Schema::table('order_payments', fn (Blueprint $table) => $table->dropIndex(['provider_ref']));
        Schema::table('shop_settings', fn (Blueprint $table) => $table->dropColumn(['stripe_enabled', 'stripe_secret_key', 'stripe_webhook_secret']));
    }
};
