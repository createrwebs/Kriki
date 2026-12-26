<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\BlueprintSource;
use App\Lab\Builder\TemplateCatalog;
use App\Lab\Publish\SiteSeo;
use App\Models\LabProject;
use App\Models\LabPublication;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SiteSeoTest extends TestCase
{
    use RefreshDatabase;

    private const SHELL = '<!doctype html><html lang="th"><head><meta charset="utf-8"><title>Old</title></head><body><div id="root"></div></body></html>';

    public function test_a_page_can_have_its_own_description(): void
    {
        $bp = $this->clinic();
        $bp['pages'][1]['description'] = 'บริการขูดหินปูน อุดฟัน และจัดฟัน ราคาชัดเจน';

        $this->assertSame($bp, (new BlueprintSchema)->validate($bp));
    }

    public function test_a_description_longer_than_search_results_show_is_refused(): void
    {
        $bp = $this->clinic();
        $bp['pages'][1]['description'] = str_repeat('ก', 161);

        $this->expectException(ValidationException::class);
        (new BlueprintSchema)->validate($bp);
    }

    public function test_the_compiled_site_carries_a_title_and_description_for_every_page(): void
    {
        $bp = $this->clinic();
        $bp['pages'][1]['description'] = 'บริการทั้งหมดของคลินิก';
        $bp['pages'][0]['sections'][0]['body'] .= "\n[Hero Image: https://images.unsplash.com/photo-1606811971618-4486d14f3f99]";

        $files = (new BlueprintSource)->compile($bp, (string) Str::uuid(), 1)['files'];
        $seo = json_decode($files['public/seo.json'], true);

        $this->assertSame('คลินิกฟันดี', $seo['name']);
        $this->assertSame(array_column($bp['pages'], 'route'), array_keys($seo['pages']));
        $this->assertSame('คลินิกฟันดี', $seo['pages']['/']['title']);
        $this->assertSame('บริการ | คลินิกฟันดี', $seo['pages']['/services']['title']);
        $this->assertSame('บริการทั้งหมดของคลินิก', $seo['pages']['/services']['description']);
        $this->assertStringStartsWith('แนะนำร้านหรือคลินิกของคุณ', $seo['pages']['/']['description']);
        $this->assertStringNotContainsString('[Hero Image', $seo['pages']['/']['description']);
        $this->assertSame('https://images.unsplash.com/photo-1606811971618-4486d14f3f99', $seo['pages']['/']['image']);
        $this->assertSame('https://images.unsplash.com/photo-1606811971618-4486d14f3f99', $seo['pages']['/services']['image'], 'pages without a picture share the home picture');
    }

    public function test_the_page_shell_gets_the_pages_own_tags(): void
    {
        [$html, $status] = SiteSeo::page(self::SHELL, $this->seo(), '/services', 'https://clinic.example.com');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>บริการ | คลินิก</title>', $html);
        $this->assertStringNotContainsString('<title>Old</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="ขูดหินปูน &amp; อุดฟัน">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="บริการ | คลินิก">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://images.unsplash.com/x">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://clinic.example.com/services">', $html);
    }

    public function test_thai_paths_and_trailing_slashes_find_their_page(): void
    {
        $seo = $this->seo();
        $seo['pages']['/จองคิว'] = ['title' => 'จองคิว | คลินิก', 'description' => '', 'image' => null];

        [$html, $status] = SiteSeo::page(self::SHELL, $seo, '/'.rawurlencode('จองคิว').'/', 'https://clinic.example.com');

        $this->assertSame(200, $status);
        $this->assertStringContainsString('<title>จองคิว | คลินิก</title>', $html);
    }

    public function test_a_path_that_is_not_a_page_is_reported_as_not_found(): void
    {
        [$html, $status] = SiteSeo::page(self::SHELL, $this->seo(), '/no-such-page', 'https://clinic.example.com');

        $this->assertSame(404, $status);
        $this->assertStringContainsString('<meta name="robots" content="noindex">', $html);
    }

    public function test_markup_in_page_text_cannot_break_out_of_the_tags(): void
    {
        $seo = $this->seo();
        $seo['pages']['/services']['title'] = '</title><script>alert(1)</script>';

        [$html] = SiteSeo::page(self::SHELL, $seo, '/services', 'https://clinic.example.com');

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
    }

    public function test_a_site_built_before_this_change_is_served_as_it_was(): void
    {
        [$html, $status] = SiteSeo::page(self::SHELL, null, '/anything', 'https://clinic.example.com');

        $this->assertSame([self::SHELL, 200], [$html, $status]);
    }

    public function test_sitemap_and_robots_point_search_engines_at_every_page(): void
    {
        $sitemap = SiteSeo::sitemap($this->seo(), 'https://clinic.example.com');

        $this->assertStringContainsString('<loc>https://clinic.example.com/</loc>', $sitemap);
        $this->assertStringContainsString('<loc>https://clinic.example.com/services</loc>', $sitemap);
        $this->assertStringContainsString('Sitemap: https://clinic.example.com/sitemap.xml', SiteSeo::robots('https://clinic.example.com'));
    }

    public function test_a_published_site_answers_with_each_pages_tags_a_sitemap_and_a_404(): void
    {
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        config(['app.url' => 'https://krikkit.test']);
        $owner = User::forceCreate(['name' => 'Dentist', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $project = LabProject::create(['user_id' => $owner->id, 'title' => 'คลินิก', 'project_type' => 'react', 'workspace_status' => 'ready']);
        LabPublication::query()->forceCreate(['lab_project_id' => $project->id, 'kind' => LabPublication::KIND_SUBDOMAIN, 'subdomain' => 'clinic', 'status' => LabPublication::STATUS_LIVE, 'published_at' => now()]);
        $root = storage_path('app/lab/live/'.$project->uuid);
        File::ensureDirectoryExists($root);
        File::put($root.'/index.html', self::SHELL);
        File::put($root.'/seo.json', json_encode($this->seo(), JSON_UNESCAPED_UNICODE));

        try {
            $page = $this->get('https://clinic.krikkit.test/services');
            $page->assertOk();
            $this->assertStringContainsString('<title>บริการ | คลินิก</title>', $page->getContent());

            $this->get('https://clinic.krikkit.test/')->assertOk();
            $this->assertStringContainsString('<title>คลินิก</title>', $this->get('https://clinic.krikkit.test/')->getContent());
            $this->get('https://clinic.krikkit.test/nope')->assertNotFound();
            $this->assertStringContainsString('<loc>https://clinic.krikkit.test/services</loc>', $this->get('https://clinic.krikkit.test/sitemap.xml')->assertOk()->getContent());
            $this->assertStringContainsString('Sitemap: https://clinic.krikkit.test/sitemap.xml', $this->get('https://clinic.krikkit.test/robots.txt')->assertOk()->getContent());
        } finally {
            File::deleteDirectory($root);
        }
    }

    private function seo(): array
    {
        return ['name' => 'คลินิก', 'pages' => [
            '/' => ['title' => 'คลินิก', 'description' => 'คลินิกทันตกรรม', 'image' => 'https://images.unsplash.com/x'],
            '/services' => ['title' => 'บริการ | คลินิก', 'description' => 'ขูดหินปูน & อุดฟัน', 'image' => 'https://images.unsplash.com/x'],
        ]];
    }

    private function clinic(): array
    {
        return (new TemplateCatalog)->blueprint('business', 'booking-clinic', 'คลินิกฟันดี');
    }
}
