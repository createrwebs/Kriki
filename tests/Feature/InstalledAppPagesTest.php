<?php

namespace Tests\Feature;

use App\Installer\Callbacks\AdminCreated;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

final class InstalledAppPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
    }

    public function test_a_fresh_app_sends_visitors_to_the_installer(): void
    {
        $this->get('/')->assertRedirect('/install');
        $this->get('/install')->assertOk();
    }

    public function test_public_pages_load_once_installed(): void
    {
        $this->markInstalled();

        foreach (['/', '/login', '/register', '/pricing', '/blog', '/contact'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_the_owner_reaches_dashboard_lab_and_builder(): void
    {
        $this->markInstalled();
        $owner = User::forceCreate(['name' => 'Owner Test', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123')]);
        (new AdminCreated)($owner);

        $this->actingAs($owner->fresh());
        foreach (['/dashboard', '/dashboard/finance', '/dashboard/settings/themes', '/lab', '/lab/builder'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_a_signed_in_member_sees_their_home_page(): void
    {
        $this->markInstalled();
        $member = User::forceCreate(['name' => 'Member Test', 'email' => 'member@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);

        $this->actingAs($member)->get('/')->assertOk()->assertSee('Member Test');
    }
}
