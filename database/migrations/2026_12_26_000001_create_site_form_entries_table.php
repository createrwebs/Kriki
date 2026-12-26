<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_form_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained()->cascadeOnDelete();
            $table->char('section_id', 36);
            $table->string('form_title', 160);
            $table->json('data');
            $table->string('status', 16)->default('new');
            $table->char('ip_hash', 64)->nullable();
            $table->timestamps();
            $table->index(['lab_project_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_form_entries');
    }
};
