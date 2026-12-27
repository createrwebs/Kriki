<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSource;
use App\Lab\Builder\TemplateCatalog;
use Tests\TestCase;

final class BuilderFormEndpointTest extends TestCase
{
    public function test_a_compiled_site_carries_the_address_its_forms_send_to(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'business-studio', 'บริษัทรับเหมา');
        $files = (new BlueprintSource)->compile($blueprint, '10000000-0000-4000-8000-000000000001', 1, 'https://app.example.test/api/site-forms/abc')['files'];

        $this->assertSame(['forms' => 'https://app.example.test/api/site-forms/abc'], json_decode($files['src/krikkit-site/endpoints.json'], true));
        $this->assertStringContainsString("import endpoints from './krikkit-site/endpoints.json'", $files['src/App.jsx']);
        $this->assertStringContainsString('formEndpoint={endpoints.forms}', $files['src/App.jsx']);
    }

    public function test_a_site_compiled_without_a_project_has_no_form_address(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'business-studio', 'บริษัทรับเหมา');
        $files = (new BlueprintSource)->compile($blueprint, '10000000-0000-4000-8000-000000000001', 1)['files'];

        $this->assertSame(['forms' => null], json_decode($files['src/krikkit-site/endpoints.json'], true));
    }
}
