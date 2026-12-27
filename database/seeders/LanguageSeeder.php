<?php

namespace Database\Seeders;

use App\Models\Language;
use Illuminate\Database\Seeder;

class LanguageSeeder extends Seeder
{
    public function run(): void
    {
        Language::query()->updateOrCreate(
            ['code' => 'en'],
            [
                'name' => 'English',
                'native_name' => 'English',
                'direction' => 'ltr',
                'enabled' => true,
                'is_default' => true,
            ]
        );

        // The app ships Thai texts (lang/th), so Thai can be chosen in Settings without adding it by hand.
        Language::query()->firstOrCreate(
            ['code' => 'th'],
            [
                'name' => 'Thai',
                'native_name' => 'ไทย',
                'direction' => 'ltr',
                'enabled' => true,
                'is_default' => false,
            ]
        );
    }
}
