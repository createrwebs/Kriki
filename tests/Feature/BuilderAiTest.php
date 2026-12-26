<?php

namespace Tests\Feature;

use App\Entitlement\EntitlementCatalog;
use App\Lab\Builder\TemplateCatalog;
use App\Models\AiProviderCredential;
use App\Models\UsageLedger;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BuilderAiTest extends TestCase
{
    use RefreshDatabase;

    private const BRIEF = 'เว็บบริษัทรับเหมาก่อสร้าง มีหน้าผลงาน และให้ลูกค้าติดต่อขอใบเสนอราคาได้ เน้นสีน้ำเงิน มีสินค้าวัสดุบางส่วน';

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        $this->member = User::forceCreate(['name' => 'Member', 'email' => 'member@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
    }

    public function test_the_ai_answer_is_used_as_it_is(): void
    {
        $this->enableAi();
        $answer = $this->companyBlueprint();
        $this->fakeAi(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $response = $this->plan()->assertOk()->assertJson(['source' => 'ai']);

        $blueprint = $response->json('blueprint');
        $this->assertSame(array_map(fn ($p) => count($p['sections']), $answer['pages']), array_map(fn ($p) => count($p['sections']), $blueprint['pages']));
        $headings = fn (array $bp) => array_merge(...array_map(fn ($p) => array_column($p['sections'], 'heading'), $bp['pages']));
        $this->assertSame($headings($answer), $headings($blueprint));
        $this->assertSame($answer['theme'], $blueprint['theme']);
    }

    public function test_without_a_chosen_template_the_plan_starts_from_the_template_that_fits_the_brief(): void
    {
        $this->enableAi();
        $this->fakeAi('not json');

        $this->actingAs($this->member)->postJson('/lab/builder/ai-plan', [
            'prompt' => 'เว็บคลินิกทันตกรรม ให้ลูกค้าจองคิวออนไลน์ เลือกหมอได้', 'kind' => 'business', 'title' => 'คลินิก',
        ]);

        $this->assertAskedWithTemplate('smile-dental');
    }

    public function test_a_template_the_member_chose_is_kept(): void
    {
        $this->enableAi();
        $this->fakeAi('not json');

        $this->actingAs($this->member)->postJson('/lab/builder/ai-plan', [
            'prompt' => 'เว็บคลินิกทันตกรรม ให้ลูกค้าจองคิวออนไลน์', 'kind' => 'business', 'template_id' => 'business-studio', 'title' => 'คลินิก',
        ]);

        $this->assertAskedWithTemplate('business-studio');
    }

    public function test_the_brief_picks_a_template_only_from_the_chosen_kind(): void
    {
        $catalog = new TemplateCatalog;

        $this->assertSame('booking-clinic', $catalog->suggest('business', 'ร้านทำผม รับนัดล่วงหน้า'));
        $this->assertSame('company-profile', $catalog->suggest('business', 'บริษัทรับเหมาก่อสร้าง ขอใบเสนอราคา'));
        $this->assertSame('business-studio', $catalog->suggest('business', 'ร้านกาแฟเล็ก ๆ แนะนำเมนู'));
        $this->assertSame('storefront-demo', $catalog->suggest('ecommerce', 'คลินิก จองคิว'));
        $this->assertSame('smile-dental', $catalog->suggest('other', 'Dental clinic with online booking'));
        $this->assertSame('glow-beauty', $catalog->suggest('business', 'คลินิกความงาม ดูแลผิวหน้า'));
        $this->assertSame('serene-villa', $catalog->suggest('business', 'วิลล่าริมทะเล มีสระส่วนตัว'));
        $this->assertSame('cool-home-service', $catalog->suggest('business', 'ร้านล้างแอร์และซ่อมแอร์ถึงบ้าน'));
        $this->assertSame('pro-agency', $catalog->suggest('business', 'เอเจนซีการตลาดออนไลน์'));
    }

    public function test_a_shop_brief_under_the_default_kind_becomes_an_online_shop(): void
    {
        $catalog = new TemplateCatalog;

        $this->assertSame(['ecommerce', 'storefront-demo'], $catalog->suggestPlan('business', 'ร้านขายเสื้อยืดออนไลน์ ลูกค้าหยิบใส่ตะกร้าแล้วจ่ายด้วยพร้อมเพย์'));
        $this->assertSame(['ecommerce', 'storefront-demo'], $catalog->suggestPlan('other', 'An online store for handmade soap'));
        $this->assertSame(['business', 'booking-clinic'], $catalog->suggestPlan('business', 'คลินิกจองคิว มีขายสินค้าด้วย'));
        $this->assertSame(['business', 'business-studio'], $catalog->suggestPlan('business', 'ร้านกาแฟเล็ก ๆ แนะนำเมนู'));
        $this->assertSame(['portfolio', 'portfolio-editorial'], $catalog->suggestPlan('portfolio', 'ขายภาพถ่าย'));
    }

    public function test_the_plan_says_which_kind_it_used(): void
    {
        $this->enableAi();
        $this->fakeAi('not json');

        $this->actingAs($this->member)->postJson('/lab/builder/ai-plan', [
            'prompt' => 'ร้านขายเสื้อยืดออนไลน์ มีไซส์และสี หยิบใส่ตะกร้าได้', 'kind' => 'business', 'title' => 'ร้านเสื้อ',
        ]);

        $this->assertAskedWithTemplate('storefront-demo');
    }

    public function test_a_good_ai_answer_uses_credits(): void
    {
        $this->enableAi();
        $this->fakeAi(json_encode($this->companyBlueprint(), JSON_UNESCAPED_UNICODE));

        $this->plan()->assertOk();

        $this->assertGreaterThan(0, $this->creditsUsed());
    }

    public function test_without_ai_the_builder_says_so_and_invents_nothing(): void
    {
        Http::fake();

        $this->plan()->assertStatus(503)->assertJsonMissingPath('blueprint')
            ->assertJsonPath('message', fn (string $message) => str_contains($message, 'AI'));

        Http::assertNothingSent();
        $this->assertSame(0, $this->creditsUsed());
    }

    public function test_a_broken_ai_answer_changes_nothing_and_costs_nothing(): void
    {
        $this->enableAi();
        $this->fakeAi('Sorry, I cannot help with that.');

        $this->plan()->assertStatus(502)->assertJsonMissingPath('blueprint');

        $this->assertSame(0, $this->creditsUsed());
    }

    public function test_an_ai_answer_that_breaks_the_rules_costs_nothing(): void
    {
        $this->enableAi();
        $bad = $this->companyBlueprint();
        $bad['pages'] = [];
        $this->fakeAi(json_encode($bad, JSON_UNESCAPED_UNICODE));

        $this->plan()->assertStatus(502);

        $this->assertSame(0, $this->creditsUsed());
    }

    public function test_a_failed_ai_edit_keeps_the_draft_as_it_was(): void
    {
        $this->enableAi();
        Http::fake(['ai.test/*' => Http::response(['error' => ['message' => 'overloaded']], 503)]);
        $draft = $this->companyBlueprint();

        $this->actingAs($this->member)->postJson('/lab/builder/ai-edit', ['prompt' => 'เปลี่ยนหัวข้อหน้าแรก', 'scope' => 'all', 'blueprint' => $draft])
            ->assertStatus(502)->assertJsonMissingPath('blueprint');

        $this->assertSame(0, $this->creditsUsed());
    }

    public function test_a_reserved_route_gets_a_readable_name(): void
    {
        $this->enableAi();
        $answer = $this->companyBlueprint();
        $answer['pages'][1]['route'] = '/projects';
        $this->fakeAi(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $routes = array_column($this->plan()->assertOk()->json('blueprint.pages'), 'route');

        $this->assertContains('/portfolio', $routes);
    }

    public function test_the_ai_is_told_which_routes_it_cannot_use(): void
    {
        $this->enableAi();
        $this->fakeAi(json_encode($this->companyBlueprint(), JSON_UNESCAPED_UNICODE));

        $this->plan()->assertOk();

        Http::assertSent(fn (HttpRequest $request) => str_contains($request->body(), '/projects') && str_contains($request->body(), 'reserved'));
    }

    public function test_ai_buttons_that_go_somewhere_real_are_kept_and_others_dropped(): void
    {
        $this->enableAi();
        $answer = $this->companyBlueprint();
        $answer['pages'][0]['sections'][0]['action'] = ['label' => 'เกี่ยวกับเรา', 'href' => '/about'];
        $answer['pages'][0]['sections'][1]['action'] = ['label' => 'กดเลย', 'href' => 'javascript:alert(1)'];
        $answer['pages'][1]['sections'][0]['action'] = ['label' => 'ไปหน้าที่ไม่มี', 'href' => '/nowhere'];
        $this->fakeAi(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $blueprint = $this->plan()->assertOk()->json('blueprint');

        $this->assertSame(['label' => 'เกี่ยวกับเรา', 'href' => '/about'], $blueprint['pages'][0]['sections'][0]['action']);
        $this->assertArrayNotHasKey('action', $blueprint['pages'][0]['sections'][1]);
        $this->assertArrayNotHasKey('action', $blueprint['pages'][1]['sections'][0]);
    }

    public function test_the_ai_is_told_how_to_make_buttons(): void
    {
        $this->enableAi();
        $this->fakeAi(json_encode($this->companyBlueprint(), JSON_UNESCAPED_UNICODE));

        $this->plan()->assertOk();

        Http::assertSent(fn (HttpRequest $request) => str_contains($request->body(), '`action`'));
    }

    public function test_an_ai_edit_that_leaves_out_contact_details_keeps_the_owners(): void
    {
        $this->enableAi();
        $draft = $this->companyBlueprint();
        $draft['shared']['contact'] = ['phone' => '021234567', 'line' => '@mankong'];
        $answer = $draft;
        unset($answer['shared']['contact']);
        $answer['pages'][0]['sections'][0]['heading'] = 'หัวข้อใหม่';
        $this->fakeAi(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $blueprint = $this->actingAs($this->member)->postJson('/lab/builder/ai-edit', ['prompt' => 'เปลี่ยนหัวข้อหน้าแรก', 'scope' => 'all', 'blueprint' => $draft])
            ->assertOk()->json('blueprint');

        $this->assertSame('หัวข้อใหม่', $blueprint['pages'][0]['sections'][0]['heading']);
        $this->assertSame(['phone' => '021234567', 'line' => '@mankong'], $blueprint['shared']['contact']);
    }

    public function test_bad_contact_details_from_the_ai_are_dropped(): void
    {
        $this->enableAi();
        $answer = $this->companyBlueprint();
        $answer['shared']['contact'] = ['phone' => '021234567', 'line' => 'https://evil.test', 'whatsapp' => '1'];
        $this->fakeAi(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $blueprint = $this->plan()->assertOk()->json('blueprint');

        $this->assertSame(['phone' => '021234567'], $blueprint['shared']['contact']);
    }

    public function test_page_descriptions_from_the_ai_are_kept_and_cut_to_length(): void
    {
        $this->enableAi();
        $answer = $this->companyBlueprint();
        $answer['pages'][0]['description'] = 'รับเหมาก่อสร้างบ้านและอาคารในเชียงใหม่';
        $answer['pages'][1]['description'] = str_repeat('ก', 300);
        $this->fakeAi(json_encode($answer, JSON_UNESCAPED_UNICODE));

        $blueprint = $this->plan()->assertOk()->json('blueprint');

        $this->assertSame('รับเหมาก่อสร้างบ้านและอาคารในเชียงใหม่', $blueprint['pages'][0]['description']);
        $this->assertSame(160, mb_strlen($blueprint['pages'][1]['description']));
    }

    private function plan()
    {
        return $this->actingAs($this->member)->postJson('/lab/builder/ai-plan', [
            'prompt' => self::BRIEF, 'kind' => 'business', 'template_id' => 'business-studio', 'title' => 'บริษัทรับเหมา',
        ]);
    }

    private function assertAskedWithTemplate(string $templateId): void
    {
        Http::assertSent(function (HttpRequest $request) use ($templateId) {
            $text = collect(json_decode($request->body(), true)['messages'] ?? [])->map(fn ($m) => is_string($m['content']) ? $m['content'] : json_encode($m['content'], JSON_UNESCAPED_UNICODE))->implode("\n");

            return str_contains($text, '"template_id":"'.$templateId.'"');
        });
    }

    private function enableAi(): void
    {
        AiProviderCredential::query()->updateOrCreate(['provider' => 'openai'], ['api_key' => 'test-key', 'enabled' => true, 'base_url' => 'https://ai.test/v1', 'api_driver' => 'openai_compatible']);
        Cache::flush();
    }

    private function fakeAi(string $content): void
    {
        Http::fake(['ai.test/*' => Http::response([
            'id' => 'chatcmpl-test', 'object' => 'chat.completion',
            'choices' => [['index' => 0, 'finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => $content]]],
            'usage' => ['prompt_tokens' => 2000, 'completion_tokens' => 1500, 'total_tokens' => 3500],
        ])]);
    }

    private function creditsUsed(): int
    {
        return (int) UsageLedger::query()->where('user_id', $this->member->id)->where('code', EntitlementCatalog::LAB_CREDITS)->sum('consumed');
    }

    private function companyBlueprint(): array
    {
        $bp = (new TemplateCatalog)->blueprint('business', 'business-studio', 'บริษัทรับเหมา', self::BRIEF);
        $bp['theme']['palette'] = 'indigo';
        $bp['shared']['brand'] = 'บริษัท มั่นคงก่อสร้าง';
        $bp['pages'][0]['sections'][0]['heading'] = 'รับเหมาก่อสร้างครบวงจร';
        if (count($bp['pages']) < 2) {
            $bp['pages'][] = ['id' => (string) Str::uuid(), 'title' => 'ผลงาน', 'route' => '/works', 'navigation' => true, 'sections' => [
                ['id' => (string) Str::uuid(), 'type' => 'text', 'variant' => 'default', 'heading' => 'ผลงานของเรา', 'body' => 'บ้านและอาคารที่เราสร้าง', 'items' => []],
            ]];
        }

        return $bp;
    }
}
