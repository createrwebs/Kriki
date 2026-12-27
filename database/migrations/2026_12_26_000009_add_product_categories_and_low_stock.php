<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Product categories, and the stock level at which the owner hears that a product is running low. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('category', 60)->nullable()->after('description');
        });
        Schema::table('shop_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('low_stock_at')->nullable()->default(3)->after('order_hold_hours');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('category'));
        Schema::table('shop_settings', fn (Blueprint $table) => $table->dropColumn('low_stock_at'));
    }
};
