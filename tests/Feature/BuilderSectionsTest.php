<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\BriefCheck;
use App\Lab\Builder\TemplateCatalog;
use App\Models\AiProviderCredential;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BuilderSectionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_company_template_uses_the_new_sections_and_passes_the_schema(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'company-profile', 'บริษัทตัวอย่าง');
        $types = collect($blueprint['pages'])->flatMap(fn (array $page) => array_column($page['sections'], 'type'))->unique()->values()->all();

        foreach (['gallery', 'testimonials', 'faq', 'map'] as $type) $this->assertContains($type, $types);
        $this->assertSame($blueprint, (new BlueprintSchema)->validate($blueprint));
    }

    public function test_there_are_ten_briefs_and_each_names_known_sections(): void
    {
        $briefs = app(BriefCheck::class)->briefs();
        $known = [...array_column((new TemplateCatalog)->all()['section_types'], 'id'), 'form'];

        $this->assertCount(10, $briefs);
        $this->assertCount(10, array_unique(array_column($briefs, 'id')));
        foreach ($briefs as $brief) {
            foreach ([...$brief['expect']['sections'], ...($brief['expect']['avoid'] ?? [])] as $kind) $this->assertContains($kind, $known, $brief['id']);
        }
    }

    public function test_an_answer_that_matches_its_brief_passes(): void
    {
        $this->assertSame([], app(BriefCheck::class)->problems($this->brief('dental-clinic'), $this->dentalAnswer()));
    }

    public function test_answers_that_miss_the_brief_are_named(): void
    {
        $check = app(BriefCheck::class);
        $brief = $this->brief('dental-clinic');

        $noBooking = $this->dentalAnswer();
        $noBooking['pages'][0]['sections'] = array_values(array_filter($noBooking['pages'][0]['sections'], fn ($s) => $s['type'] !== 'booking'));
        $noBooking['pages'][2]['sections'][0]['type'] = 'text';
        $this->assertContains('missing a booking section', $check->problems($brief, $noBooking));

        $withShop = $this->dentalAnswer();
        $withShop['pages'][1]['sections'][] = $this->section('products', 'สินค้า');
        $withShop['pages'][1]['sections'][] = $this->section('cards', 'ตะกร้า [widget:cart]', [['id' => (string) Str::uuid(), 'title' => 'ยาสีฟัน ฿99', 'body' => '']]);
        $problems = $check->problems($brief, $withShop);
        $this->assertContains('has a products section the brief did not ask for', $problems);
        $this->assertContains('builds a fake cart from cards', $problems);

        $this->assertSame(['does not pass the schema: '], array_map(fn ($p) => substr($p, 0, strlen('does not pass the schema: ')), $check->problems($brief, ['pages' => []])));
    }

    public function test_the_brief_run_checks_each_ai_answer_and_saves_them(): void
    {
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        Storage::fake('local');
        User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        AiProviderCredential::query()->updateOrCreate(['provider' => 'openai'], ['api_key' => 'test-key', 'enabled' => true, 'base_url' => 'https://ai.test/v1', 'api_driver' => 'openai_compatible']);
        Cache::flush();
        Http::fake(['ai.test/*' => Http::response([
            'id' => 'chatcmpl-test', 'object' => 'chat.completion',
            'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => json_encode($this->dentalAnswer(), JSON_UNESCAPED_UNICODE)]]],
            'usage' => ['prompt_tokens' => 2000, 'completion_tokens' => 1500, 'total_tokens' => 3500],
        ])]);

        $this->artisan('builder:check-briefs', ['email' => 'owner@example.test', '--only' => 'dental-clinic'])
            ->expectsOutputToContain('PASS  dental-clinic')->assertSuccessful();
        $this->artisan('builder:check-briefs', ['email' => 'owner@example.test', '--only' => 'tshirt-shop'])
            ->expectsOutputToContain('FAIL  tshirt-shop')->assertFailed();
        $this->assertCount(2, Storage::disk('local')->files('ai-brief-runs'));
    }

    private function dentalAnswer(): array
    {
        $bp = (new TemplateCatalog)->blueprint('business', 'booking-clinic', 'คลินิกทันตกรรมยิ้มสวย');
        $bp['pages'][3]['sections'][] = $this->section('map', 'ที่ตั้งคลินิก', [], '99 ถนนบางนา-ตราด กรุงเทพฯ');

        return $bp;
    }

    private function section(string $type, string $heading, array $items = [], string $body = ''): array
    {
        return ['id' => (string) Str::uuid(), 'type' => $type, 'variant' => 'default', 'heading' => $heading, 'body' => $body, 'items' => $items];
    }

    private function brief(string $id): array
    {
        return collect(app(BriefCheck::class)->briefs())->firstWhere('id', $id);
    }
}
