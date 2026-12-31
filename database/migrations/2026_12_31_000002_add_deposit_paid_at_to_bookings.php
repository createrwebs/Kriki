<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** When Stripe said a booking's deposit was paid, so the owner's report can count deposits by day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dateTime('deposit_paid_at')->nullable()->after('deposit_due_at');
            $table->index(['lab_project_id', 'deposit_paid_at']);
        });
        // Deposits paid before this change: the last change to the booking is the closest record of when.
        DB::table('bookings')->whereIn('deposit_status', ['paid', 'late', 'mismatch'])->whereNull('deposit_paid_at')
            ->update(['deposit_paid_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex(['lab_project_id', 'deposit_paid_at']);
            $table->dropColumn('deposit_paid_at');
        });
    }
};
