<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\BlueprintSource;
use App\Lab\Builder\SiteLinks;
use App\Lab\Builder\TemplateCatalog;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class SiteButtonsTest extends TestCase
{
    public function test_links_a_business_needs_are_accepted(): void
    {
        $routes = ['/', '/booking', '/contact'];
        $section = '0b0f6b6e-6a59-4f5c-9a43-6a7d0f1b2c3d';

        foreach (['/booking', '/', '/contact#s-'.$section, 'tel:02-123-4567', 'tel:+66812345678', 'mailto:hello@example.co.th', 'https://line.me/R/ti/p/@shop', 'https://lin.ee/abc123', 'https://www.facebook.com/shop'] as $href) {
            $this->assertNull(SiteLinks::problem($href, $routes), $href);
        }
    }

    public function test_links_that_could_harm_or_go_nowhere_are_refused(): void
    {
        $routes = ['/', '/booking'];

        foreach (['javascript:alert(1)', 'http://example.com', '/missing', '/booking#top', 'tel:abc', 'mailto:not-an-email', 'mailto:a@b.co?subject=x', 'https://exa mple.com', 'https://x.test/"onmouseover', '//evil.test', 'data:text/html,x', ''] as $href) {
            $this->assertNotNull(SiteLinks::problem($href, $routes), $href);
        }
    }

    public function test_a_section_button_passes_the_schema(): void
    {
        $bp = $this->blueprint();
        $bp['pages'][0]['sections'][0]['action'] = ['label' => 'จองคิวเลย', 'href' => '/booking'];

        $this->assertSame($bp, (new BlueprintSchema)->validate($bp));
    }

    public function test_a_button_to_a_page_that_does_not_exist_is_refused(): void
    {
        $bp = $this->blueprint();
        $bp['pages'][0]['sections'][0]['action'] = ['label' => 'ไปหน้านี้', 'href' => '/nowhere'];

        try {
            (new BlueprintSchema)->validate($bp);
            $this->fail('expected a validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pages.0.sections.0.action.href', $e->errors());
        }
    }

    public function test_a_button_needs_words(): void
    {
        $bp = $this->blueprint();
        $bp['pages'][0]['sections'][0]['action'] = ['label' => '   ', 'href' => '/booking'];

        $this->expectException(ValidationException::class);
        (new BlueprintSchema)->validate($bp);
    }

    public function test_every_template_hero_has_a_working_button(): void
    {
        $catalog = new TemplateCatalog;
        foreach ($catalog->all()['templates'] as $template) {
            $bp = $catalog->blueprint($template['kinds'][0], $template['id'], 'ร้านตัวอย่าง');
            $hero = $bp['pages'][0]['sections'][0];
            $routes = array_column($bp['pages'], 'route');

            $this->assertSame('hero', $hero['type'], $template['id']);
            $this->assertArrayHasKey('action', $hero, $template['id']);
            $this->assertNull(SiteLinks::problem($hero['action']['href'], $routes), $template['id']);
            $this->assertSame($bp, (new BlueprintSchema)->validate($bp), $template['id']);
        }
    }

    public function test_the_booking_template_sends_visitors_to_the_booking_page(): void
    {
        $bp = (new TemplateCatalog)->blueprint('business', 'booking-clinic', 'คลินิกฟันดี');

        $this->assertSame('/booking', $bp['pages'][0]['sections'][0]['action']['href']);
    }

    public function test_the_compiled_site_ships_the_link_rules(): void
    {
        $files = (new BlueprintSource)->compile($this->blueprint(), (string) Str::uuid(), 1)['files'];

        $this->assertArrayHasKey('src/krikkit-site/links.js', $files);
        $this->assertStringContainsString("from './links.js'", $files['src/krikkit-site/SitePage.jsx']);
    }

    private function blueprint(): array
    {
        return (new TemplateCatalog)->blueprint('business', 'booking-clinic', 'คลินิกฟันดี');
    }
}
