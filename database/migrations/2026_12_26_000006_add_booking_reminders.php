<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_settings', function (Blueprint $table): void {
            $table->boolean('send_reminders')->default(true)->after('auto_confirm');
        });
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dateTime('reminded_at')->nullable()->after('status');
            $table->index(['status', 'reminded_at', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex(['status', 'reminded_at', 'starts_at']);
            $table->dropColumn('reminded_at');
        });
        Schema::table('booking_settings', function (Blueprint $table): void {
            $table->dropColumn('send_reminders');
        });
    }
};
