<?php

namespace App\Livewire\Studio\Options;

use App\Lab\LabProjectAccess;
use App\Livewire\Studio\Traits\HasStudioChrome;
use App\Models\LabProject;
use App\Models\SitePost;
use App\Support\Seo\PageSeo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/** The site owner's news desk for one Builder site: write, publish and remove posts that its news section shows. */
#[Layout('components.layouts.app')]
class ProjectPostsComponent extends Component
{
    use HasStudioChrome;
    use WithFileUploads;

    public LabProject $project;
    public array $form = [];
    public ?int $editingId = null;
    public $image = null;

    public function mount(LabProject $project, PageSeo $seo): void
    {
        $this->authorizeOwner($project);
        $this->project = $project;
        $seo->page(['title' => __('studio.News and articles'), 'index' => false, 'follow' => false]);
        $this->resetForm();
    }

    public function save(): void
    {
        $this->authorizeOwner($this->project);
        $data = $this->validate([
            'form.title' => ['required', 'string', 'max:160'],
            'form.summary' => ['nullable', 'string', 'max:300'],
            'form.body' => ['required', 'string', 'max:20000'],
            'form.publish' => ['boolean'],
            'form.publish_on' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'image' => ['nullable', 'image', 'max:3072'],
        ], attributes: [
            'form.title' => __('studio.Title'), 'form.summary' => __('studio.Short summary'), 'form.body' => __('studio.Article'), 'image' => __('studio.Picture'),
        ])['form'];

        $tz = $this->project->bookingSettingsOrDefault()->timezone;
        $existing = $this->editingId ? $this->project->sitePosts()->findOrFail($this->editingId) : null;
        $publishedAt = null;
        if ($data['publish'] ?? false) {
            // A time the owner picks is in the site's own time zone. With none, keep the first publish time, or now.
            $publishedAt = filled($data['publish_on'] ?? null)
                ? \Carbon\CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['publish_on'], $tz)->utc()
                : ($existing?->published_at ?? now());
        }
        $values = [
            'title' => trim($data['title']),
            'summary' => filled($data['summary'] ?? null) ? trim($data['summary']) : null,
            'body' => trim($data['body']),
            'published_at' => $publishedAt,
        ];
        if ($this->image) $values['image_path'] = $this->image->store('site-posts/'.$this->project->uuid, 'public');

        if ($existing) {
            if (isset($values['image_path']) && $existing->image_path) Storage::disk('public')->delete($existing->image_path);
            $existing->update($values);
        } else {
            $this->project->sitePosts()->create($values);
        }
        $this->resetForm();
    }

    public function edit(int $postId): void
    {
        $post = $this->project->sitePosts()->findOrFail($postId);
        $tz = $this->project->bookingSettingsOrDefault()->timezone;
        $this->editingId = $post->id;
        $this->image = null;
        $this->form = [
            'title' => $post->title, 'summary' => $post->summary ?? '', 'body' => $post->body,
            'publish' => $post->published_at !== null,
            'publish_on' => $post->published_at?->setTimezone($tz)->format('Y-m-d\TH:i') ?? '',
        ];
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function delete(int $postId): void
    {
        $this->authorizeOwner($this->project);
        $post = $this->project->sitePosts()->findOrFail($postId);
        if ($post->image_path) Storage::disk('public')->delete($post->image_path);
        $post->delete();
        if ($this->editingId === $postId) $this->resetForm();
    }

    public function render(): View
    {
        return view('livewire.studio.options.project-posts', [
            ...$this->chromeData(),
            'posts' => $this->project->sitePosts()->orderByRaw('published_at is null desc')->latest('published_at')->latest('id')->get(),
            'timezone' => $this->project->bookingSettingsOrDefault()->timezone,
        ]);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->image = null;
        $this->form = ['title' => '', 'summary' => '', 'body' => '', 'publish' => true, 'publish_on' => ''];
        $this->resetValidation();
    }

    private function authorizeOwner(LabProject $project): void
    {
        try {
            LabProjectAccess::assertOwner($project, auth()->user());
        } catch (AuthorizationException) {
            abort(403);
        }
    }
}
