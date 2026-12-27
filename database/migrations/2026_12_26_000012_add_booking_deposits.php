<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A deposit a service can ask for, paid through the site's Stripe account, and where each booking's deposit stands. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_services', function (Blueprint $table): void {
            $table->unsignedInteger('deposit_satang')->nullable()->after('price_satang');
        });
        Schema::table('bookings', function (Blueprint $table): void {
            $table->unsignedInteger('deposit_satang')->nullable()->after('status');
            $table->string('deposit_status', 16)->nullable()->after('deposit_satang'); // due, paid, failed, mismatch, late, expired
            $table->string('deposit_session', 120)->nullable()->after('deposit_status');
            $table->dateTime('deposit_due_at')->nullable()->after('deposit_session');
            $table->index('deposit_session');
            $table->index(['status', 'deposit_due_at']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex(['deposit_session']);
            $table->dropIndex(['status', 'deposit_due_at']);
            $table->dropColumn(['deposit_satang', 'deposit_status', 'deposit_session', 'deposit_due_at']);
        });
        Schema::table('booking_services', fn (Blueprint $table) => $table->dropColumn('deposit_satang'));
    }
};
