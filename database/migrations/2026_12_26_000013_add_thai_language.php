<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Sites installed before Thai was offered get it too; it is not made the default. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('languages') || DB::table('languages')->where('code', 'th')->exists()) return;
        if (! DB::table('languages')->exists()) return; // A fresh install: the installer's seeder adds the languages.

        DB::table('languages')->insert([
            'public_id' => (string) Str::ulid(), 'code' => 'th', 'name' => 'Thai', 'native_name' => 'ไทย', 'direction' => 'ltr',
            'enabled' => true, 'is_default' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Leave Thai in place: an owner may have chosen it, and removing it would switch their site's language.
    }
};
