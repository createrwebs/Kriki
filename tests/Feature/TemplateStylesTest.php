<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\BlueprintSource;
use App\Lab\Builder\TemplateCatalog;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class TemplateStylesTest extends TestCase
{
    private const STYLED = ['smile-dental', 'glow-beauty', 'serene-villa', 'cool-home-service', 'pro-agency'];

    public function test_each_styled_template_starts_with_its_own_look(): void
    {
        $catalog = new TemplateCatalog;
        $styles = [];
        foreach (self::STYLED as $id) {
            $blueprint = $catalog->blueprint('business', $id, 'เว็บตัวอย่าง');
            $this->assertArrayHasKey('style', $blueprint['theme'], $id);
            $this->assertNotSame('classic', $blueprint['theme']['style'], $id);
            $styles[] = $blueprint['theme']['style'];
        }

        $this->assertSame(['bold', 'corporate', 'fresh', 'luxe'], $this->sorted($styles));
    }

    public function test_an_older_template_keeps_the_classic_look(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'business-studio', 'เว็บตัวอย่าง');

        $this->assertSame(['palette' => 'forest', 'font' => 'sans', 'radius' => 'soft'], $blueprint['theme']);
    }

    public function test_the_owner_can_switch_the_style_but_not_to_one_that_does_not_exist(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'smile-dental', 'เว็บตัวอย่าง');
        $blueprint['theme']['style'] = 'luxe';
        $this->assertSame('luxe', (new BlueprintSchema)->validate($blueprint)['theme']['style']);

        $blueprint['theme']['style'] = 'neon';
        try {
            (new BlueprintSchema)->validate($blueprint);
            $this->fail('An unknown style was accepted.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('theme.style', $error->errors());
        }
    }

    public function test_a_published_site_carries_its_layouts_heading_font_and_pictures(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'serene-villa', 'วิลล่า');

        $files = (new BlueprintSource)->compile($blueprint, '10000000-0000-4000-8000-000000000001', 1)['files'];

        $this->assertSame(file_get_contents(resource_path('js/builder/styled.jsx')), $files['src/krikkit-site/styled.jsx']);
        $this->assertStringContainsString('noto-serif-thai:', $files['index.html']);
        $this->assertStringContainsString('noto-sans-thai:', $files['index.html']);
        $this->assertArrayHasKey('public/assets/templates/villa-hero.svg', $files);
        $this->assertSame(file_get_contents(public_path('assets/templates/villa-hero.svg')), $files['public/assets/templates/villa-hero.svg']);
        $this->assertArrayHasKey('styles', json_decode($files['src/krikkit-site/catalog.json'], true));
    }

    public function test_only_pictures_that_come_with_the_templates_are_copied(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'smile-dental', 'คลินิก');
        $blueprint['pages'][0]['sections'][0]['body'] = "ข้อความ\n[Section Image: /assets/templates/../../.env]";

        $files = (new BlueprintSource)->compile($blueprint, '10000000-0000-4000-8000-000000000001', 1)['files'];

        foreach (array_keys($files) as $path) {
            $this->assertStringNotContainsString('.env', $path);
        }
    }

    public function test_every_picture_a_template_names_exists(): void
    {
        foreach ((new TemplateCatalog)->all()['templates'] as $template) {
            preg_match_all('~/assets/templates/([a-z0-9\-]+\.svg)~', json_encode($template, JSON_UNESCAPED_SLASHES), $matches);
            foreach (array_unique($matches[1]) as $file) {
                $this->assertFileExists(public_path('assets/templates/'.$file), $template['id']);
            }
        }
    }

    private function sorted(array $styles): array
    {
        $unique = array_values(array_unique($styles));
        sort($unique);

        return $unique;
    }
}
