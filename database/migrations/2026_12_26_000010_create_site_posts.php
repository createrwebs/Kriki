<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** News and articles a site owner writes for their own Builder site. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_posts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_project_id')->constrained()->cascadeOnDelete();
            $table->char('key', 8);
            $table->string('title', 160);
            $table->string('summary', 300)->nullable();
            $table->text('body');
            $table->string('image_path', 255)->nullable();
            $table->dateTime('published_at')->nullable(); // null = draft
            $table->timestamps();
            $table->unique(['lab_project_id', 'key']);
            $table->index(['lab_project_id', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_posts');
    }
};
