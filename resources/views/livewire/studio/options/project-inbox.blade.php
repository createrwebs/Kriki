<x-studio.frame :user="$user" :site="$site" :plan-title="$planTitle" :pack-offer="$packOffer">
    <section class="kd-head">
        <div class="kd-head-row">
            <div class="min-w-0">
                <h1 class="kd-title">{{ __('studio.Form inbox') }}</h1>
                <p class="kd-sub">
                    {{ $project->title ?: __('studio.Untitled') }} · {{ __('studio.:count unread', ['count' => $unread]) }}
                </p>
            </div>
            <a href="{{ route('projects') }}" class="kd-back"><span aria-hidden="true">←</span> {{ __('studio.Projects') }}</a>
        </div>
    </section>

    <div class="kd-body">
        @if ($entries->isEmpty())
            <krikkit:empty :title="__('studio.No messages yet')" :copy="__('studio.Messages people send through this website’s forms appear here.')" />
        @else
            <div class="flex flex-col gap-3">
                @foreach ($entries as $entry)
                    <article wire:key="site-form-entry-{{ $entry->id }}" @class(['kd-card', 'is-fresh' => $entry->status === 'new'])>
                        <header class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-krikkit-fg">
                                    {{ $entry->form_title }}
                                    @if ($entry->status === 'new')
                                        <span class="kd-pill kd-pill--new ml-1">{{ __('studio.New') }}</span>
                                    @endif
                                </p>
                                <p class="text-[11px] text-krikkit-muted">{{ $entry->created_at?->timezone(config('app.timezone'))->format('j M Y H:i') }}</p>
                            </div>
                            <div class="flex gap-2">
                                @if ($entry->status === 'new')
                                    <button type="button" wire:click="markRead({{ $entry->id }})" class="kd-btn">{{ __('studio.Mark as read') }}</button>
                                @endif
                                <button type="button" wire:click="remove({{ $entry->id }})" wire:confirm="{{ __('studio.Delete this message?') }}" class="kd-btn kd-btn--danger">{{ __('studio.Delete') }}</button>
                            </div>
                        </header>
                        <dl class="mt-4 grid gap-3 rounded-xl bg-krikkit-soft/50 p-4 sm:grid-cols-2">
                            @foreach ($entry->data as $field)
                                <div class="min-w-0">
                                    <dt class="text-[11px] text-krikkit-muted">{{ $field['label'] }}</dt>
                                    <dd class="whitespace-pre-line break-words text-sm text-krikkit-fg">{{ $field['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </article>
                @endforeach
            </div>
            <div class="mt-6">{{ $entries->links() }}</div>
        @endif
    </div>
</x-studio.frame>
