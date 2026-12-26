<?php

namespace Tests\Feature;

use App\Lab\Publish\PublishedOrigin;
use App\Lab\SiteWorkspace;
use App\Lab\StudioProjectDesk;
use App\Livewire\Studio\Options\ProjectInboxComponent;
use App\Mail\SiteFormEntryMail;
use App\Models\LabProject;
use App\Models\SiteFormEntry;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

final class SiteFormEntriesTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = '11111111-1111-4111-8111-111111111111';
    private const HERO = '22222222-2222-4222-8222-222222222222';
    private const NAME = '33333333-3333-4333-8333-333333333331';
    private const EMAIL = '33333333-3333-4333-8333-333333333332';
    private const SERVICE = '33333333-3333-4333-8333-333333333333';
    private const DETAIL = '33333333-3333-4333-8333-333333333334';
    private const SLIP = '33333333-3333-4333-8333-333333333335';

    private User $owner;
    private LabProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();

        $this->owner = User::forceCreate(['name' => 'Site Owner', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'ร้านซ่อมแอร์', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->writeSite($this->project);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(app(SiteWorkspace::class)->root($this->project));
        parent::tearDown();
    }

    public function test_a_visitor_can_send_a_form_and_the_owner_is_emailed(): void
    {
        Mail::fake();

        $this->postForm(['fields' => [
            self::NAME => 'สมชาย ใจดี',
            self::EMAIL => 'somchai@example.test',
            self::SERVICE => 'ล้างแอร์',
            self::DETAIL => "แอร์ไม่เย็น\nห้องนอนชั้นสอง",
        ]])->assertCreated()->assertJson(['ok' => true]);

        $entry = SiteFormEntry::sole();
        $this->assertSame($this->project->id, $entry->lab_project_id);
        $this->assertSame(self::FORM, $entry->section_id);
        $this->assertSame('ขอใบเสนอราคา', $entry->form_title);
        $this->assertSame('new', $entry->status);
        $this->assertSame([
            ['id' => self::NAME, 'label' => 'ชื่อ', 'value' => 'สมชาย ใจดี'],
            ['id' => self::EMAIL, 'label' => 'อีเมล', 'value' => 'somchai@example.test'],
            ['id' => self::SERVICE, 'label' => 'บริการที่สนใจ', 'value' => 'ล้างแอร์'],
            ['id' => self::DETAIL, 'label' => 'รายละเอียดงาน', 'value' => "แอร์ไม่เย็น\nห้องนอนชั้นสอง"],
        ], $entry->data);

        Mail::assertQueued(SiteFormEntryMail::class, fn (SiteFormEntryMail $mail) => $mail->hasTo('owner@example.test') && $mail->entry->is($entry));

        $html = (new SiteFormEntryMail($entry))->render();
        $this->assertStringContainsString('ขอใบเสนอราคา', $html);
        $this->assertStringContainsString('somchai@example.test', $html);
        $this->assertStringContainsString(route('projects.inbox', $this->project), $html);
    }

    public function test_a_section_that_is_not_a_form_cannot_take_entries(): void
    {
        $this->postForm(['fields' => [self::NAME => 'x']], section: self::HERO)->assertNotFound();
        $this->assertSame(0, SiteFormEntry::count());
    }

    public function test_an_unknown_project_cannot_take_entries(): void
    {
        $this->postJson('/api/site-forms/99999999-9999-4999-8999-999999999999/'.self::FORM, ['fields' => [self::NAME => 'x']], ['Origin' => $this->appOrigin()])
            ->assertNotFound();
    }

    public function test_a_project_without_a_builder_site_cannot_take_entries(): void
    {
        $plain = LabProject::create(['user_id' => $this->owner->id, 'title' => 'Plain', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $this->postForm(['fields' => [self::NAME => 'x']], project: $plain)->assertNotFound();
    }

    public function test_a_bad_email_address_is_refused(): void
    {
        $this->postForm(['fields' => [self::NAME => 'สมชาย', self::EMAIL => 'not-an-email']])
            ->assertUnprocessable()->assertJsonValidationErrors(['fields.'.self::EMAIL]);
        $this->assertSame(0, SiteFormEntry::count());
    }

    public function test_fields_the_form_does_not_have_are_refused(): void
    {
        $this->postForm(['fields' => [self::NAME => 'สมชาย', 'admin' => 'yes']])->assertUnprocessable();
        $this->assertSame(0, SiteFormEntry::count());
    }

    public function test_a_choice_outside_the_select_options_is_refused(): void
    {
        $this->postForm(['fields' => [self::NAME => 'สมชาย', self::SERVICE => 'ขายบ้าน']])
            ->assertUnprocessable()->assertJsonValidationErrors(['fields.'.self::SERVICE]);
    }

    public function test_an_empty_form_is_refused(): void
    {
        $this->postForm(['fields' => [self::NAME => '   ', self::EMAIL => '']])->assertUnprocessable();
        $this->assertSame(0, SiteFormEntry::count());
    }

    public function test_file_fields_are_not_accepted_yet(): void
    {
        $this->postForm(['fields' => [self::NAME => 'สมชาย', self::SLIP => 'slip.jpg']])->assertUnprocessable();
    }

    public function test_a_filled_honeypot_is_accepted_quietly_but_not_stored(): void
    {
        Mail::fake();
        $this->postForm(['fields' => [self::NAME => 'bot'], 'website' => 'http://spam.test'])->assertCreated();
        $this->assertSame(0, SiteFormEntry::count());
        Mail::assertNothingQueued();
    }

    public function test_the_browser_preflight_is_answered_for_an_allowed_origin(): void
    {
        $this->call('OPTIONS', $this->url(), server: ['HTTP_ORIGIN' => $this->appOrigin(), 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST'])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', $this->appOrigin())
            ->assertHeader('Access-Control-Allow-Methods', 'POST, OPTIONS');
    }

    public function test_an_unknown_origin_is_refused(): void
    {
        $this->postForm(['fields' => [self::NAME => 'สมชาย']], origin: 'https://evil.example')->assertForbidden();
        $this->assertSame(0, SiteFormEntry::count());
    }

    public function test_repeated_sends_from_one_visitor_are_slowed_down(): void
    {
        Mail::fake();
        for ($i = 0; $i < 5; $i++) {
            $this->postForm(['fields' => [self::NAME => 'สมชาย '.$i]])->assertCreated();
        }
        $this->postForm(['fields' => [self::NAME => 'สมชาย 6']])->assertTooManyRequests();
        $this->assertSame(5, SiteFormEntry::count());
    }

    public function test_the_owner_reads_entries_in_the_project_inbox(): void
    {
        $entry = $this->project->formEntries()->create([
            'section_id' => self::FORM, 'form_title' => 'ขอใบเสนอราคา', 'status' => 'new',
            'data' => [['id' => self::NAME, 'label' => 'ชื่อ', 'value' => 'สมหญิง รักดี']],
        ]);

        $this->actingAs($this->owner)->get('/projects/'.$this->project->uuid.'/inbox')
            ->assertOk()->assertSee('ขอใบเสนอราคา')->assertSee('สมหญิง รักดี');

        Livewire::actingAs($this->owner)
            ->test(ProjectInboxComponent::class, ['project' => $this->project])
            ->call('markRead', $entry->id);
        $this->assertSame('read', $entry->fresh()->status);

        Livewire::actingAs($this->owner)
            ->test(ProjectInboxComponent::class, ['project' => $this->project])
            ->call('remove', $entry->id);
        $this->assertNull($entry->fresh());
    }

    public function test_the_projects_page_links_to_each_project_inbox(): void
    {
        $this->actingAs($this->owner)->get('/projects')
            ->assertOk()->assertSee(route('projects.inbox', $this->project), false);
    }

    public function test_a_duplicated_site_sends_its_forms_to_its_own_inbox(): void
    {
        $root = app(SiteWorkspace::class)->root($this->project);
        File::put($root.'/src/krikkit-site/endpoints.json', json_encode(['forms' => url('/api/site-forms/'.$this->project->uuid)]));

        $copy = app(StudioProjectDesk::class)->duplicate($this->owner, $this->project->uuid);

        try {
            $endpoints = json_decode(File::get(app(SiteWorkspace::class)->root($copy).'/src/krikkit-site/endpoints.json'), true);
            $this->assertSame(url('/api/site-forms/'.$copy->uuid), $endpoints['forms']);
        } finally {
            File::deleteDirectory(app(SiteWorkspace::class)->root($copy));
        }
    }

    public function test_someone_else_cannot_open_the_inbox(): void
    {
        $other = User::forceCreate(['name' => 'Other', 'email' => 'other@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->actingAs($other)->get('/projects/'.$this->project->uuid.'/inbox')->assertForbidden();
    }

    private function url(?LabProject $project = null, string $section = self::FORM): string
    {
        return '/api/site-forms/'.($project ?? $this->project)->uuid.'/'.$section;
    }

    private function postForm(array $payload, string $section = self::FORM, ?LabProject $project = null, ?string $origin = null)
    {
        return $this->postJson($this->url($project, $section), $payload, ['Origin' => $origin ?? $this->appOrigin()]);
    }

    private function appOrigin(): string
    {
        return app(PublishedOrigin::class)->appOrigin();
    }

    private function writeSite(LabProject $project): void
    {
        $item = fn (string $id, string $title, string $body) => ['id' => $id, 'title' => $title, 'body' => $body];
        $site = ['kind' => 'website', 'title' => 'ร้านซ่อมแอร์', 'pages' => [[
            'id' => '44444444-4444-4444-8444-444444444444', 'title' => 'หน้าแรก', 'route' => '/', 'navigation' => true,
            'sections' => [
                ['id' => self::HERO, 'type' => 'hero', 'variant' => 'split', 'heading' => 'ซ่อมแอร์ถึงบ้าน', 'body' => 'บริการทั่วกรุงเทพ', 'items' => []],
                ['id' => self::FORM, 'type' => 'contact', 'variant' => 'form', 'heading' => 'ขอใบเสนอราคา [widget:form]', 'body' => 'กรอกข้อมูลแล้วเราจะติดต่อกลับ', 'items' => [
                    $item(self::NAME, 'ชื่อ', 'ชื่อและนามสกุล'),
                    $item(self::EMAIL, 'อีเมล', 'you@example.com'),
                    $item(self::SERVICE, 'บริการที่สนใจ', '[type:select] ตัวเลือก: ล้างแอร์, ซ่อมแอร์, ติดตั้งใหม่'),
                    $item(self::DETAIL, 'รายละเอียดงาน', '[type:textarea] เล่าอาการให้เราฟัง'),
                    $item(self::SLIP, 'แนบสลิป', 'อัปโหลดรูป'),
                ]],
            ],
        ]]];

        $root = app(SiteWorkspace::class)->root($project);
        File::ensureDirectoryExists($root.'/src/krikkit-site');
        File::put($root.'/src/krikkit-site/site.json', json_encode($site, JSON_UNESCAPED_UNICODE));
    }
}
