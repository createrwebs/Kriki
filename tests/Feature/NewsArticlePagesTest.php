<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSource;
use App\Lab\Builder\TemplateCatalog;
use App\Lab\Publish\SiteSeo;
use App\Models\LabProject;
use App\Models\LabPublication;
use App\Models\SitePost;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Every published post on a site with a news section has its own page that search engines can find. */
final class NewsArticlePagesTest extends TestCase
{
    use RefreshDatabase;

    private const SHELL = '<!doctype html><html lang="th"><head><meta charset="utf-8"><title>Old</title></head><body><div id="root"></div><script type="module" src="/assets/index.js"></script></body></html>';

    public function test_the_compiled_site_says_whether_it_has_a_news_section(): void
    {
        $company = (new TemplateCatalog)->blueprint('business', 'company-profile', 'บริษัทตัวอย่าง');
        $clinic = (new TemplateCatalog)->blueprint('business', 'booking-clinic', 'คลินิก');

        $this->assertTrue(json_decode((new BlueprintSource)->compile($company, (string) Str::uuid(), 1)['files']['public/seo.json'], true)['news']);
        $this->assertFalse(json_decode((new BlueprintSource)->compile($clinic, (string) Str::uuid(), 1)['files']['public/seo.json'], true)['news']);
    }

    public function test_only_a_news_site_has_post_pages_and_a_page_of_its_own_wins(): void
    {
        $seo = $this->seo();

        $this->assertSame('ab12cd34', SiteSeo::articleKey($seo, '/news/ab12cd34'));
        $this->assertSame('ab12cd34', SiteSeo::articleKey($seo, '/news/ab12cd34/'));
        $this->assertNull(SiteSeo::articleKey($seo, '/news/AB12CD34'));
        $this->assertNull(SiteSeo::articleKey($seo, '/news/ab12cd3'));
        $this->assertNull(SiteSeo::articleKey([...$seo, 'news' => false], '/news/ab12cd34'));
        $this->assertNull(SiteSeo::articleKey(['name' => 'x', 'pages' => $seo['pages']], '/news/ab12cd34'), 'a site built before this change');

        $seo['pages']['/news/ab12cd34'] = ['title' => 'หน้าเจ้าของ', 'description' => '', 'image' => null];
        $this->assertNull(SiteSeo::articleKey($seo, '/news/ab12cd34'));
    }

    public function test_a_post_page_gets_its_own_title_description_and_article_markup(): void
    {
        $html = SiteSeo::article(self::SHELL, $this->seo(), $this->samplePost(), 'https://build.example.com');

        $this->assertStringContainsString('<title>เปิดโครงการบ้านใหม่ | บริษัทรับเหมา</title>', $html);
        $this->assertStringNotContainsString('<title>Old</title>', $html);
        $this->assertStringContainsString('<meta name="description" content="บ้านเดี่ยว 3 ห้องนอน &amp; สวนหน้าบ้าน">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://build.example.com/news/ab12cd34">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString('<meta property="og:image" content="https://app.example.com/storage/site-posts/a.jpg">', $html);
        $this->assertStringContainsString('<meta property="article:published_time" content="2026-12-28T03:00:00+00:00">', $html);

        preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $html, $m);
        $data = json_decode($m[1] ?? '', true);
        $this->assertSame('Article', $data['@type']);
        $this->assertSame('เปิดโครงการบ้านใหม่', $data['headline']);
        $this->assertSame('2026-12-29T01:00:00+00:00', $data['dateModified']);
        $this->assertSame('บริษัทรับเหมา', $data['publisher']['name']);

        // The post's words are in the page itself, inside the box the site's script draws into.
        $this->assertStringContainsString('<div id="root"><article class="bp-prerender">', $html);
        $this->assertStringContainsString('<h1>เปิดโครงการบ้านใหม่</h1>', $html);
        $this->assertStringContainsString('<p>ย่อหน้าแรก</p><p>ย่อหน้าที่สอง</p>', $html);
        $this->assertStringContainsString('<script type="module" src="/assets/index.js"></script>', $html);
    }

    public function test_a_post_without_a_summary_is_described_by_its_first_words(): void
    {
        $post = [...$this->samplePost(), 'summary' => null, 'image' => null, 'body' => str_repeat('ก', 200)];

        $html = SiteSeo::article(self::SHELL, $this->seo(), $post, 'https://build.example.com');

        $this->assertMatchesRegularExpression('~<meta name="description" content="ก{154}…">~u', $html);
        $this->assertStringNotContainsString('og:image', $html);
    }

    public function test_markup_in_a_post_cannot_break_out_of_the_page(): void
    {
        $post = [...$this->samplePost(), 'title' => '</title></script><script>alert(1)</script>', 'body' => '<img src=x onerror=alert(2)>'];

        $html = SiteSeo::article(self::SHELL, $this->seo(), $post, 'https://build.example.com');

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertSame(1, substr_count($html, '</title>'));
    }

    public function test_the_sitemap_lists_each_post_page(): void
    {
        $sitemap = SiteSeo::sitemap($this->seo(), 'https://build.example.com', [
            ['key' => 'ab12cd34', 'lastmod' => '2026-12-29T01:00:00+00:00'],
            ['key' => '../etc', 'lastmod' => null],
        ]);

        $this->assertStringContainsString('<url><loc>https://build.example.com/news/ab12cd34</loc><lastmod>2026-12-29T01:00:00+00:00</lastmod></url>', $sitemap);
        $this->assertStringNotContainsString('etc', $sitemap);
    }

    public function test_a_published_site_serves_each_published_post_at_its_own_address(): void
    {
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        config(['app.url' => 'https://krikkit.test']);
        $this->travelTo(now()->parse('2026-12-28 03:00:00'));
        $owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $project = LabProject::create(['user_id' => $owner->id, 'title' => 'บริษัทรับเหมา', 'project_type' => 'react', 'workspace_status' => 'ready']);
        LabPublication::query()->forceCreate(['lab_project_id' => $project->id, 'kind' => LabPublication::KIND_SUBDOMAIN, 'subdomain' => 'builder', 'status' => LabPublication::STATUS_LIVE, 'published_at' => now()]);
        $live = $project->sitePosts()->create(['title' => 'เปิดโครงการบ้านใหม่', 'summary' => 'บ้านเดี่ยว 3 ห้องนอน', 'body' => "ย่อหน้าแรก\n\nย่อหน้าที่สอง", 'published_at' => now()->subHour()]);
        $draft = $project->sitePosts()->create(['title' => 'ร่างบทความ', 'body' => 'ยังไม่เสร็จ']);
        $later = $project->sitePosts()->create(['title' => 'ข่าวปีหน้า', 'body' => 'รอก่อน', 'published_at' => now()->addDay()]);
        $root = storage_path('app/lab/live/'.$project->uuid);
        File::ensureDirectoryExists($root);
        File::put($root.'/index.html', self::SHELL);
        File::put($root.'/seo.json', json_encode($this->seo(), JSON_UNESCAPED_UNICODE));

        try {
            $page = $this->get('https://builder.krikkit.test/news/'.$live->key)->assertOk();
            $this->assertStringContainsString('<title>เปิดโครงการบ้านใหม่ | บริษัทรับเหมา</title>', $page->getContent());
            $this->assertStringContainsString('<h1>เปิดโครงการบ้านใหม่</h1>', $page->getContent());
            $this->assertStringContainsString('<p><time datetime="2026-12-28T02:00:00+00:00">28 ธ.ค. 2569</time></p>', $page->getContent());

            foreach ([$draft, $later] as $hidden) {
                $missing = $this->get('https://builder.krikkit.test/news/'.$hidden->key)->assertNotFound();
                $this->assertStringContainsString('<meta name="robots" content="noindex">', $missing->getContent());
                $this->assertStringNotContainsString($hidden->title, $missing->getContent());
            }
            $this->get('https://builder.krikkit.test/news/zzzzzzzz')->assertNotFound();

            $sitemap = $this->get('https://builder.krikkit.test/sitemap.xml')->assertOk()->getContent();
            $this->assertStringContainsString('<loc>https://builder.krikkit.test/news/'.$live->key.'</loc>', $sitemap);
            $this->assertStringNotContainsString($draft->key, $sitemap);
            $this->assertStringNotContainsString($later->key, $sitemap);

            // A site whose pages have no news section keeps post addresses as "not found".
            File::put($root.'/seo.json', json_encode([...$this->seo(), 'news' => false], JSON_UNESCAPED_UNICODE));
            $this->get('https://builder.krikkit.test/news/'.$live->key)->assertNotFound();
            $this->assertStringNotContainsString('/news/', $this->get('https://builder.krikkit.test/sitemap.xml')->getContent());
        } finally {
            File::deleteDirectory($root);
        }
    }

    public function test_the_site_script_opens_a_post_page_on_the_news_section(): void
    {
        $app = (string) file_get_contents(resource_path('builder/generated-app.jsx'));
        $page = (string) file_get_contents(resource_path('js/builder/SitePage.jsx'));

        $this->assertStringContainsString('articlePage(path)', $app);
        $this->assertStringContainsString("s.type === 'news'", $app);
        $this->assertStringContainsString('article={section.article || null}', $page);
        $this->assertStringContainsString('href={`/news/${post.key}`}', $page);
    }

    private function seo(): array
    {
        return ['name' => 'บริษัทรับเหมา', 'news' => true, 'pages' => [
            '/' => ['title' => 'บริษัทรับเหมา', 'description' => 'รับเหมาก่อสร้าง', 'image' => null],
            '/news' => ['title' => 'ข่าวสาร | บริษัทรับเหมา', 'description' => 'ข่าวและบทความ', 'image' => null],
        ]];
    }

    private function samplePost(): array
    {
        return [
            'key' => 'ab12cd34',
            'title' => 'เปิดโครงการบ้านใหม่',
            'summary' => 'บ้านเดี่ยว 3 ห้องนอน & สวนหน้าบ้าน',
            'body' => "ย่อหน้าแรก\n\nย่อหน้าที่สอง",
            'image' => 'https://app.example.com/storage/site-posts/a.jpg',
            'published_at' => '2026-12-28T03:00:00+00:00',
            'updated_at' => '2026-12-29T01:00:00+00:00',
            'date' => '28 ธ.ค. 2569',
        ];
    }
}
