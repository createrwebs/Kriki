<x-studio.frame :user="$user" :site="$site" :plan-title="$planTitle" :pack-offer="$packOffer">
    <section class="px-4 pb-6 pt-8 sm:px-6 sm:pt-10 lg:px-10">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight text-krikkit-fg sm:text-3xl">{{ __('studio.Form inbox') }}</h1>
                <p class="mt-1 text-sm text-krikkit-muted">
                    {{ $project->title ?: __('studio.Untitled') }} · {{ __('studio.:count unread', ['count' => $unread]) }}
                </p>
            </div>
            <krikkit:button href="{{ route('projects') }}" size="sm" variant="ghost">{{ __('studio.Projects') }}</krikkit:button>
        </div>
    </section>

    <div class="px-4 pb-10 sm:px-6 lg:px-10">
        @if ($entries->isEmpty())
            <krikkit:empty :title="__('studio.No messages yet')" :copy="__('studio.Messages people send through this website’s forms appear here.')" />
        @else
            <div class="flex flex-col gap-3">
                @foreach ($entries as $entry)
                    <article wire:key="site-form-entry-{{ $entry->id }}" @class([
                        'rounded-xl border p-4',
                        'border-krikkit-fg/30 bg-krikkit-surface' => $entry->status === 'new',
                        'border-krikkit-line' => $entry->status !== 'new',
                    ])>
                        <header class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-krikkit-fg">
                                    {{ $entry->form_title }}
                                    @if ($entry->status === 'new')
                                        <span class="ml-1 rounded-full bg-krikkit-soft px-2 py-0.5 text-[11px] text-krikkit-fg">{{ __('studio.New') }}</span>
                                    @endif
                                </p>
                                <p class="text-[11px] text-krikkit-muted">{{ $entry->created_at?->timezone(config('app.timezone'))->format('j M Y H:i') }}</p>
                            </div>
                            <div class="flex gap-2">
                                @if ($entry->status === 'new')
                                    <button type="button" wire:click="markRead({{ $entry->id }})" class="cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-krikkit-fg-soft hover:bg-krikkit-soft">{{ __('studio.Mark as read') }}</button>
                                @endif
                                <button type="button" wire:click="remove({{ $entry->id }})" wire:confirm="{{ __('studio.Delete this message?') }}" class="cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/40">{{ __('studio.Delete') }}</button>
                            </div>
                        </header>
                        <dl class="mt-3 grid gap-2 sm:grid-cols-2">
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
