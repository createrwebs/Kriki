<?php

namespace Tests\Feature;

use App\Models\Language;
use App\Models\LabProject;
use App\Models\User;
use App\Support\Site\SiteSettings;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class ThaiLanguageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
    }

    public function test_a_new_install_offers_thai_and_keeps_english_as_the_default(): void
    {
        $this->assertTrue(Language::query()->where('code', 'th')->where('enabled', true)->exists());
        $this->assertArrayHasKey('th', Language::options());
        $this->assertSame('en', Language::defaultCode());
    }

    public function test_with_thai_chosen_the_back_office_pages_are_in_thai(): void
    {
        app(SiteSettings::class)->put('general', ['locale' => 'th']);
        $owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $project = LabProject::create(['user_id' => $owner->id, 'title' => 'คลินิก', 'project_type' => 'react', 'workspace_status' => 'ready']);

        $this->actingAs($owner)->get('/projects/'.$project->uuid.'/bookings')->assertOk()->assertSee('ตารางนัด')->assertSee('บริการและเวลาเปิด');
    }

    public function test_an_existing_install_gets_thai_without_changing_its_default(): void
    {
        Language::query()->where('code', 'th')->delete();

        (require database_path('migrations/2026_12_26_000013_add_thai_language.php'))->up();

        $this->assertTrue(Language::query()->where('code', 'th')->where('enabled', true)->exists());
        $this->assertSame('en', Language::defaultCode());
    }
}
