<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock kept per choice, such as each size and colour of a shirt: {"M / ดำ": 4, "L / ดำ": 0}.
 * Null keeps one stock for the whole product. When set, products.stock holds the total.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->json('choice_stock')->nullable()->after('stock');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('choice_stock'));
    }
};
