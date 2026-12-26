<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The provider's payment id (a PayPal capture), so a refund can find the invoice it belongs to. */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->string('provider_payment_id')->nullable()->after('provider_subscription_id');
            $table->index(['driver', 'provider_payment_id']);
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropIndex(['driver', 'provider_payment_id']);
            $table->dropColumn('provider_payment_id');
        });
    }
};
