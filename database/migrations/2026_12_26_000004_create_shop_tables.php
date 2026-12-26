<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Products and orders for a Builder site's shop, kept in the platform's own database. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shop_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('shipping_fee_satang')->default(0);
            $table->unsignedInteger('free_shipping_over_satang')->nullable();
            $table->unsignedSmallInteger('order_hold_hours')->default(24);
            $table->boolean('accept_orders')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('description', 2000)->nullable();
            $table->unsignedInteger('price_satang');
            $table->unsignedInteger('stock')->nullable(); // null = no limit
            $table->json('options')->nullable();
            $table->string('image_path', 255)->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['lab_project_id', 'active', 'sort']);
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained()->cascadeOnDelete();
            $table->string('number', 16);
            $table->string('status', 24)->default('awaiting_payment');
            $table->unsignedInteger('subtotal_satang');
            $table->unsignedInteger('shipping_satang');
            $table->unsignedInteger('total_satang');
            $table->json('customer');
            $table->text('shipping_address');
            $table->text('note')->nullable();
            $table->char('idempotency_key', 36);
            $table->char('access_token_hash', 64);
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('shipped_at')->nullable();
            $table->string('tracking_number', 80)->nullable();
            $table->string('cancel_reason', 24)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->unique(['lab_project_id', 'number']);
            $table->unique(['lab_project_id', 'idempotency_key']);
            $table->index(['lab_project_id', 'status', 'created_at']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->string('choice', 160)->nullable();
            $table->unsignedInteger('unit_price_satang');
            $table->unsignedSmallInteger('qty');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('products');
        Schema::dropIfExists('shop_settings');
    }
};
