<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\BlueprintSource;
use App\Lab\Builder\SiteEndpoints;
use App\Lab\Builder\TemplateCatalog;
use Tests\TestCase;

final class BuilderFormEndpointTest extends TestCase
{
    public function test_a_compiled_site_carries_the_addresses_its_forms_and_bookings_use(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'business-studio', 'บริษัทรับเหมา');
        $endpoints = ['forms' => 'https://app.example.test/api/site-forms/abc', 'bookings' => 'https://app.example.test/api/site-bookings/abc', 'shop' => 'https://app.example.test/api/site-shop/abc', 'posts' => 'https://app.example.test/api/site-posts/abc'];
        $files = (new BlueprintSource)->compile($blueprint, '10000000-0000-4000-8000-000000000001', 1, $endpoints)['files'];

        $this->assertSame($endpoints, json_decode($files['src/krikkit-site/endpoints.json'], true));
        $this->assertStringContainsString("import endpoints from './krikkit-site/endpoints.json'", $files['src/App.jsx']);
        $this->assertStringContainsString('formEndpoint={endpoints.forms}', $files['src/App.jsx']);
        $this->assertStringContainsString('bookingEndpoint={endpoints.bookings}', $files['src/App.jsx']);
        $this->assertStringContainsString('shopEndpoint={endpoints.shop}', $files['src/App.jsx']);
        $this->assertStringContainsString('postsEndpoint={endpoints.posts}', $files['src/App.jsx']);
    }

    public function test_the_addresses_for_a_project_point_at_that_project(): void
    {
        $this->assertSame([
            'forms' => url('/api/site-forms/10000000-0000-4000-8000-0000000000aa'),
            'bookings' => url('/api/site-bookings/10000000-0000-4000-8000-0000000000aa'),
            'shop' => url('/api/site-shop/10000000-0000-4000-8000-0000000000aa'),
            'posts' => url('/api/site-posts/10000000-0000-4000-8000-0000000000aa'),
        ], SiteEndpoints::for('10000000-0000-4000-8000-0000000000aa'));
    }

    public function test_a_site_compiled_without_a_project_has_no_addresses(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'business-studio', 'บริษัทรับเหมา');
        $files = (new BlueprintSource)->compile($blueprint, '10000000-0000-4000-8000-000000000001', 1)['files'];

        $this->assertSame(['forms' => null, 'bookings' => null, 'shop' => null, 'posts' => null], json_decode($files['src/krikkit-site/endpoints.json'], true));
    }

    public function test_the_booking_template_has_a_booking_section_and_passes_the_schema(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'booking-clinic', 'คลินิกฟันยิ้ม');
        $types = collect($blueprint['pages'])->flatMap(fn (array $page) => array_column($page['sections'], 'type'));

        $this->assertContains('booking', $types->all());
        $this->assertSame($blueprint, (new BlueprintSchema)->validate($blueprint));
    }

    public function test_the_shop_template_sells_from_a_products_section(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('ecommerce', 'storefront-demo', 'ร้านเสื้อยืด');
        $types = collect($blueprint['pages'])->flatMap(fn (array $page) => array_column($page['sections'], 'type'));

        $this->assertContains('products', $types->all());
        $this->assertStringNotContainsString('[widget:cart]', json_encode($blueprint, JSON_UNESCAPED_UNICODE));
        $this->assertSame($blueprint, (new BlueprintSchema)->validate($blueprint));
    }
}
