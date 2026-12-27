<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Appointments that visitors book on a Builder site, kept in the platform's own database. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('timezone', 64)->default('Asia/Bangkok');
            $table->unsignedSmallInteger('slot_interval_min')->default(30);
            $table->unsignedInteger('min_notice_min')->default(60);
            $table->unsignedSmallInteger('max_days_ahead')->default(60);
            $table->boolean('shared_schedule')->default(true);
            $table->boolean('auto_confirm')->default(true);
            $table->timestamps();
        });

        Schema::create('booking_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('duration_min');
            $table->unsignedInteger('price_satang')->nullable();
            $table->unsignedTinyInteger('capacity')->default(1);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['lab_project_id', 'active', 'sort']);
        });

        Schema::create('booking_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // ISO: 1 = Monday ... 7 = Sunday
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestamps();
            $table->index(['lab_project_id', 'weekday']);
        });

        Schema::create('booking_closures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('note', 160)->nullable();
            $table->timestamps();
            $table->unique(['lab_project_id', 'date']);
        });

        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('service_name', 120);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('customer_name', 120);
            $table->string('phone', 40);
            $table->string('email', 254)->nullable();
            $table->text('note')->nullable();
            $table->string('status', 16)->default('confirmed');
            $table->char('cancel_token_hash', 64)->unique();
            $table->char('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['lab_project_id', 'starts_at']);
            $table->index(['lab_project_id', 'status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
        Schema::dropIfExists('booking_closures');
        Schema::dropIfExists('booking_hours');
        Schema::dropIfExists('booking_services');
        Schema::dropIfExists('booking_settings');
    }
};
