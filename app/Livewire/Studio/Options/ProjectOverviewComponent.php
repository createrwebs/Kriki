<?php

namespace App\Livewire\Studio\Options;

use App\Lab\LabProjectAccess;
use App\Lab\Reports\SiteReport;
use App\Livewire\Studio\Traits\HasStudioChrome;
use App\Models\LabProject;
use App\Support\Seo\PageSeo;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One Builder site's numbers over a chosen period: sales, orders, bookings and messages, with CSV downloads. */
#[Layout('components.layouts.app')]
class ProjectOverviewComponent extends Component
{
    use HasStudioChrome;

    public const RANGES = ['today', '7d', '30d', 'custom'];

    public LabProject $project;

    #[Url]
    public string $range = '7d';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(LabProject $project, PageSeo $seo): void
    {
        try {
            LabProjectAccess::assertOwner($project, auth()->user());
        } catch (AuthorizationException) {
            abort(403);
        }
        $this->project = $project;
        $seo->page(['title' => __('studio.Site overview'), 'index' => false, 'follow' => false]);
        if (! in_array($this->range, self::RANGES, true)) $this->range = '7d';
        if ($this->range !== 'custom') $this->applyRange();
    }

    public function updatedRange(): void
    {
        if (! in_array($this->range, self::RANGES, true)) $this->range = '7d';
        if ($this->range !== 'custom') $this->applyRange();
        $this->resetValidation();
    }

    public function render(SiteReport $report): View
    {
        $valid = $this->validRange();
        $summary = $valid ? $report->summary($this->project, $this->from, $this->to) : null;

        return view('livewire.studio.options.project-overview', [
            ...$this->chromeData(),
            'summary' => $summary,
            'maxDaily' => $summary ? max(1, ...array_column($summary['daily_sales'], 'satang')) : 1,
        ]);
    }

    private function applyRange(): void
    {
        $today = CarbonImmutable::now(app(SiteReport::class)->timezone($this->project))->startOfDay();
        $this->to = $today->format('Y-m-d');
        $this->from = match ($this->range) {
            'today' => $today->format('Y-m-d'),
            '30d' => $today->subDays(29)->format('Y-m-d'),
            default => $today->subDays(6)->format('Y-m-d'),
        };
    }

    private function validRange(): bool
    {
        $validator = validator(['from' => $this->from, 'to' => $this->to], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ], ['to.after_or_equal' => __('studio.The end date must be on or after the start date.')]);
        if ($validator->fails()) {
            $this->setErrorBag($validator->errors());

            return false;
        }
        if (CarbonImmutable::parse($this->from)->diffInDays(CarbonImmutable::parse($this->to)) > 366) {
            $this->addError('to', __('studio.Choose a period of one year or less.'));

            return false;
        }

        return true;
    }
}
