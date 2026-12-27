<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\BlueprintSource;
use App\Lab\Builder\TemplateCatalog;
use App\Lab\Builder\ThemeColors;
use App\Models\AiProviderCredential;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class BrandColoursTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_readable_brand_colour_set_is_accepted_and_reaches_the_site(): void
    {
        $blueprint = $this->blueprint(['accent' => '#8b1e2d', 'background' => '#fbf7f2', 'text' => '#2a1a14']);

        $valid = (new BlueprintSchema)->validate($blueprint);
        $site = json_decode((new BlueprintSource)->compile($valid, '10000000-0000-4000-8000-000000000001', 1)['files']['src/krikkit-site/site.json'], true);

        $this->assertSame(['accent' => '#8b1e2d', 'background' => '#fbf7f2', 'text' => '#2a1a14'], $site['theme']['custom']);
    }

    public function test_text_that_is_hard_to_read_on_the_background_is_refused(): void
    {
        $this->assertRefused($this->blueprint(['accent' => '#8b1e2d', 'background' => '#ffffff', 'text' => '#c8c8c8']), 'theme.custom.text');
    }

    public function test_an_accent_too_light_for_button_text_is_refused(): void
    {
        $this->assertRefused($this->blueprint(['accent' => '#ffe14d', 'background' => '#ffffff', 'text' => '#1a1a1a']), 'theme.custom.accent');
    }

    public function test_a_colour_that_is_not_a_hex_code_is_refused(): void
    {
        $this->assertRefused($this->blueprint(['accent' => 'red', 'background' => '#ffffff', 'text' => '#1a1a1a']), 'theme.custom.accent');
        $this->assertRefused($this->blueprint(['accent' => '#8b1e2d', 'background' => 'url(evil)', 'text' => '#1a1a1a']), 'theme.custom.background');
    }

    public function test_a_dark_background_gets_a_dark_surface(): void
    {
        $this->assertSame('#ffffff', ThemeColors::surfaceFor('#fbf7f2'));
        $this->assertNotSame('#ffffff', ThemeColors::surfaceFor('#141820'));
        (new BlueprintSchema)->validate($this->blueprint(['accent' => '#f2b134', 'background' => '#141820', 'text' => '#f3f4f6']));
        $this->addToAssertionCount(1);
    }

    public function test_every_ready_made_palette_is_readable(): void
    {
        $palettes = (new TemplateCatalog)->all()['palettes'];

        $this->assertGreaterThanOrEqual(10, count($palettes));
        foreach ($palettes as $id => $palette) {
            $this->assertGreaterThanOrEqual(4.5, ThemeColors::contrast($palette['text'], $palette['background']), "$id text on background");
            $this->assertGreaterThanOrEqual(4.5, ThemeColors::contrast($palette['text'], $palette['surface']), "$id text on surface");
            $this->assertGreaterThanOrEqual(4.5, ThemeColors::contrast($palette['surface'], $palette['accent']), "$id button text on accent");
        }
    }

    public function test_thai_fonts_can_be_chosen_and_are_loaded_by_the_site(): void
    {
        $fonts = (new TemplateCatalog)->all()['fonts'];
        foreach (['sarabun', 'prompt', 'noto-sans-thai'] as $font) {
            $this->assertArrayHasKey($font, $fonts);
        }

        $blueprint = (new TemplateCatalog)->blueprint('business', 'business-studio', 'ร้านทดสอบ');
        $blueprint['theme']['font'] = 'sarabun';
        $html = (new BlueprintSource)->compile($blueprint, '10000000-0000-4000-8000-000000000001', 1)['files']['index.html'];

        $this->assertStringContainsString('family=sarabun', $html);
    }

    public function test_the_ai_can_set_brand_colours(): void
    {
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        $member = User::forceCreate(['name' => 'Member', 'email' => 'member@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        AiProviderCredential::query()->updateOrCreate(['provider' => 'openai'], ['api_key' => 'test-key', 'enabled' => true, 'base_url' => 'https://ai.test/v1', 'api_driver' => 'openai_compatible']);
        Cache::flush();
        $answer = $this->blueprint(['accent' => '#8b1e2d', 'background' => '#fbf7f2', 'text' => '#2a1a14']);
        Http::fake(['ai.test/*' => Http::response([
            'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => json_encode($answer, JSON_UNESCAPED_UNICODE)]]],
            'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 100, 'total_tokens' => 200],
        ])]);

        $this->actingAs($member)->postJson('/lab/builder/ai-plan', ['prompt' => 'ร้านอาหาร สีแดงเลือดหมู', 'kind' => 'business', 'template_id' => 'business-studio', 'title' => 'ร้านทดสอบ'])
            ->assertOk()->assertJsonPath('blueprint.theme.custom.accent', '#8b1e2d');

        Http::assertSent(fn (HttpRequest $request) => str_contains($request->body(), 'theme.custom'));
    }

    private function blueprint(array $custom): array
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'business-studio', 'ร้านทดสอบ');
        $blueprint['theme']['custom'] = $custom;

        return $blueprint;
    }

    private function assertRefused(array $blueprint, string $field): void
    {
        try {
            (new BlueprintSchema)->validate($blueprint);
            $this->fail("Expected $field to be refused.");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }
}
