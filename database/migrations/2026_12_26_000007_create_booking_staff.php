<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_staff', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained('lab_projects')->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['lab_project_id', 'active', 'sort']);
        });

        // Which services a person offers. A person with no rows here offers every service.
        Schema::create('booking_service_staff', function (Blueprint $table): void {
            $table->foreignId('booking_service_id')->constrained('booking_services')->cascadeOnDelete();
            $table->foreignId('booking_staff_id')->constrained('booking_staff')->cascadeOnDelete();
            $table->primary(['booking_service_id', 'booking_staff_id']);
        });

        Schema::table('booking_hours', function (Blueprint $table): void {
            // Null means the site's own hours; a value means that person's own hours.
            $table->foreignId('booking_staff_id')->nullable()->after('lab_project_id')->constrained('booking_staff')->cascadeOnDelete();
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->foreignId('booking_staff_id')->nullable()->after('booking_service_id')->constrained('booking_staff')->nullOnDelete();
            $table->string('staff_name', 80)->nullable()->after('service_name');
            $table->index(['booking_staff_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('booking_staff_id');
            $table->dropColumn('staff_name');
        });
        Schema::table('booking_hours', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('booking_staff_id');
        });
        Schema::dropIfExists('booking_service_staff');
        Schema::dropIfExists('booking_staff');
    }
};
