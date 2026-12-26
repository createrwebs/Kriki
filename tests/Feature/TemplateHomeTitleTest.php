<?php

namespace Tests\Feature;

use App\Lab\Builder\TemplateCatalog;
use Tests\TestCase;

final class TemplateHomeTitleTest extends TestCase
{
    public function test_every_template_names_its_home_page_in_thai(): void
    {
        foreach ((new TemplateCatalog)->all()['templates'] as $template) {
            $this->assertSame('หน้าแรก', $template['pages'][0]['title'], $template['id']);
        }
    }

    public function test_a_new_blueprint_shows_the_home_page_in_thai_in_its_menu(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('ecommerce', 'storefront-demo', 'ร้านเสื้อ');

        $this->assertSame('หน้าแรก', $blueprint['pages'][0]['title']);
        $this->assertSame('/', $blueprint['pages'][0]['route']);
    }
}
