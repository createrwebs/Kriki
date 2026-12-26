<?php

namespace App\Livewire\Studio\Options;

use App\Lab\LabProjectAccess;
use App\Livewire\Studio\Traits\HasStudioChrome;
use App\Models\LabProject;
use App\Models\SiteFormEntry;
use App\Support\Seo\PageSeo;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/** The site owner's list of what visitors sent through the forms on one Builder site. */
#[Layout('components.layouts.app')]
class ProjectInboxComponent extends Component
{
    use HasStudioChrome;
    use WithPagination;

    public LabProject $project;

    public function mount(LabProject $project, PageSeo $seo): void
    {
        $this->authorizeOwner($project);
        $this->project = $project;
        $seo->page(['title' => __('studio.Form inbox'), 'index' => false, 'follow' => false]);
    }

    public function markRead(int $entryId): void
    {
        $this->entry($entryId)->update(['status' => 'read']);
    }

    public function remove(int $entryId): void
    {
        $this->entry($entryId)->delete();
    }

    public function render(): View
    {
        return view('livewire.studio.options.project-inbox', [
            ...$this->chromeData(),
            'entries' => $this->project->formEntries()->latest()->latest('id')->paginate(20),
            'unread' => $this->project->formEntries()->where('status', 'new')->count(),
        ]);
    }

    private function entry(int $entryId): SiteFormEntry
    {
        $this->authorizeOwner($this->project);

        return $this->project->formEntries()->findOrFail($entryId);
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
