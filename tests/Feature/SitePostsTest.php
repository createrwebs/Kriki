<?php

namespace Tests\Feature;

use App\Lab\Builder\BlueprintSchema;
use App\Lab\Builder\SiteEndpoints;
use App\Lab\Builder\TemplateCatalog;
use App\Lab\Publish\PublishedOrigin;
use App\Livewire\Studio\Options\ProjectPostsComponent;
use App\Models\LabProject;
use App\Models\SitePost;
use App\Models\User;
use Database\Seeders\InstallerSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

final class SitePostsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private LabProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(InstallerSeeder::class);
        $this->markInstalled();
        $this->travelTo(now()->parse('2026-12-28 03:00:00'));
        $this->owner = User::forceCreate(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->project = LabProject::create(['user_id' => $this->owner->id, 'title' => 'บริษัทรับเหมา', 'project_type' => 'react', 'workspace_status' => 'ready']);
    }

    public function test_the_owner_writes_and_publishes_a_post(): void
    {
        Storage::fake('public');
        Livewire::actingAs($this->owner)->test(ProjectPostsComponent::class, ['project' => $this->project])
            ->set('form.title', 'เปิดโครงการบ้านใหม่ปี 2027')
            ->set('form.summary', 'บ้านเดี่ยว 3 ห้องนอน เริ่ม 2.9 ล้าน')
            ->set('form.body', "ย่อหน้าแรก\n\nย่อหน้าที่สอง")
            ->set('form.publish', true)
            ->call('save')
            ->assertHasNoErrors();

        $post = SitePost::sole();
        $this->assertMatchesRegularExpression('/^[a-z0-9]{8}$/', $post->key);
        $this->assertSame('2026-12-28 03:00:00', $post->published_at->format('Y-m-d H:i:s'));

        $this->getJson($this->api(''), $this->origin())->assertOk()
            ->assertJsonCount(1, 'posts')
            ->assertJsonPath('posts.0.key', $post->key)
            ->assertJsonPath('posts.0.title', 'เปิดโครงการบ้านใหม่ปี 2027')
            ->assertJsonPath('posts.0.summary', 'บ้านเดี่ยว 3 ห้องนอน เริ่ม 2.9 ล้าน')
            ->assertJsonPath('posts.0.date', '28 ธ.ค. 2569')
            ->assertJsonMissingPath('posts.0.body');
        $this->getJson($this->api('/'.$post->key), $this->origin())->assertOk()
            ->assertJsonPath('post.body', "ย่อหน้าแรก\n\nย่อหน้าที่สอง");
    }

    public function test_drafts_and_posts_set_for_later_stay_off_the_site(): void
    {
        $this->project->sitePosts()->create(['title' => 'ร่าง', 'body' => 'x']);
        $later = $this->project->sitePosts()->create(['title' => 'ปีหน้า', 'body' => 'x', 'published_at' => '2027-01-05 02:00:00']);
        $this->project->sitePosts()->create(['title' => 'เก่า', 'body' => 'x', 'published_at' => '2026-12-01 02:00:00']);
        $this->project->sitePosts()->create(['title' => 'ใหม่', 'body' => 'x', 'published_at' => '2026-12-20 02:00:00']);

        $this->assertSame(['ใหม่', 'เก่า'], array_column($this->getJson($this->api(''), $this->origin())->json('posts'), 'title'));
        $this->getJson($this->api('/'.$later->key), $this->origin())->assertNotFound();

        $this->travelTo(now()->parse('2027-01-05 02:00:00'));
        $this->assertSame('ปีหน้า', $this->getJson($this->api(''), $this->origin())->json('posts.0.title'));
    }

    public function test_another_sites_post_is_not_found_here(): void
    {
        $other = LabProject::create(['user_id' => $this->owner->id, 'title' => 'อื่น', 'project_type' => 'react', 'workspace_status' => 'ready']);
        $post = $other->sitePosts()->create(['title' => 'ของเขา', 'body' => 'x', 'published_at' => now()]);

        $this->getJson($this->api('/'.$post->key), $this->origin())->assertNotFound();
    }

    public function test_the_owner_edits_unpublishes_and_deletes_a_post(): void
    {
        Storage::fake('public');
        $post = $this->project->sitePosts()->create(['title' => 'เดิม', 'body' => 'x', 'published_at' => now(), 'image_path' => UploadedFile::fake()->image('a.png')->store('site-posts', 'public')]);

        $component = Livewire::actingAs($this->owner)->test(ProjectPostsComponent::class, ['project' => $this->project])
            ->call('edit', $post->id)
            ->assertSet('form.title', 'เดิม')
            ->assertSet('form.publish', true)
            ->set('form.title', 'ใหม่')
            ->set('form.publish', false)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(['ใหม่', null], [$post->fresh()->title, $post->fresh()->published_at]);

        $path = $post->image_path;
        $component->call('delete', $post->id);
        $this->assertSame(0, SitePost::count());
        Storage::disk('public')->assertMissing($path);
    }

    public function test_someone_else_cannot_open_the_posts_page(): void
    {
        $stranger = User::forceCreate(['name' => 'X', 'email' => 'x@example.test', 'password' => Hash::make('secret-pass-123'), 'email_verified_at' => now()]);
        $this->actingAs($stranger)->get(route('projects.posts', $this->project))->assertForbidden();
    }

    public function test_sites_know_where_their_posts_are(): void
    {
        $this->assertSame(url('/api/site-posts/'.$this->project->uuid), SiteEndpoints::for($this->project->uuid)['posts']);
    }

    public function test_news_team_and_pricing_sections_pass_the_schema_and_the_company_template_uses_them(): void
    {
        $blueprint = (new TemplateCatalog)->blueprint('business', 'company-profile', 'บริษัทตัวอย่าง');
        $types = collect($blueprint['pages'])->flatMap(fn (array $page) => array_column($page['sections'], 'type'))->unique()->values()->all();

        foreach (['news', 'team', 'pricing'] as $type) $this->assertContains($type, $types);
        $this->assertSame($blueprint, (new BlueprintSchema)->validate($blueprint));
    }

    private function api(string $path): string
    {
        return '/api/site-posts/'.$this->project->uuid.$path;
    }

    private function origin(): array
    {
        return ['Origin' => app(PublishedOrigin::class)->appOrigin()];
    }
}
