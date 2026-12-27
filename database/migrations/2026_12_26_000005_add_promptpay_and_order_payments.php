<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PromptPay details for a Builder site's shop, and the payments buyers make against orders. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_settings', function (Blueprint $table): void {
            $table->string('promptpay_type', 16)->nullable()->after('accept_orders');
            $table->string('promptpay_id', 20)->nullable()->after('promptpay_type');
            $table->string('promptpay_name', 120)->nullable()->after('promptpay_id');
        });

        Schema::create('order_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('method', 24);
            $table->unsignedInteger('amount_satang');
            $table->string('status', 24);
            $table->string('provider_ref', 120)->nullable();
            $table->string('slip_path', 255)->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('raw')->nullable();
            $table->timestamps();
            $table->index(['order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payments');
        Schema::table('shop_settings', function (Blueprint $table): void {
            $table->dropColumn(['promptpay_type', 'promptpay_id', 'promptpay_name']);
        });
    }
};
