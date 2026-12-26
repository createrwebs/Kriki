<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Discount codes a shop owner hands out, and the discount an order got. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discount_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('kind', 12); // percent | amount
            $table->unsignedInteger('value'); // percent 1-100, or satang
            $table->unsignedInteger('min_subtotal_satang')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['lab_project_id', 'code']);
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('discount_code_id')->nullable()->after('shipping_satang')->constrained('discount_codes')->nullOnDelete();
            $table->string('discount_code', 32)->nullable()->after('discount_code_id');
            $table->unsignedInteger('discount_satang')->default(0)->after('discount_code');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('discount_code_id');
            $table->dropColumn(['discount_code', 'discount_satang']);
        });
        Schema::dropIfExists('discount_codes');
    }
};
