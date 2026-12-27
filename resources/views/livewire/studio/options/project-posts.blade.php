@php
    $small = 'cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-krikkit-fg-soft hover:bg-krikkit-soft';
    $danger = 'cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/40';
@endphp
<x-studio.frame :user="$user" :site="$site" :plan-title="$planTitle" :pack-offer="$packOffer">
    <section class="px-4 pb-4 pt-8 sm:px-6 sm:pt-10 lg:px-10">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight text-krikkit-fg sm:text-3xl">{{ __('studio.News and articles') }}</h1>
                <p class="mt-1 text-sm text-krikkit-muted">{{ $project->title ?: __('studio.Untitled') }} · {{ __('studio.Posts show in the site\'s news section, newest first.') }}</p>
            </div>
            <krikkit:button href="{{ route('projects') }}" size="sm" variant="ghost">{{ __('studio.Projects') }}</krikkit:button>
        </div>
    </section>
    <section class="px-4 pb-10 sm:px-6 lg:px-10">
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-xl border border-krikkit-line p-4">
                <h2 class="text-base font-semibold text-krikkit-fg">{{ __('studio.Posts') }}</h2>
                @if ($posts->isEmpty())
                    <p class="mt-2 text-[13px] text-krikkit-muted">{{ __('studio.No posts yet. Write your first one on the right.') }}</p>
                @else
                    <ul class="mt-3 flex flex-col divide-y divide-krikkit-line">
                        @foreach ($posts as $post)
                            @php
                                $state = $post->published_at === null ? __('studio.Draft')
                                    : ($post->published_at->isFuture() ? __('studio.Goes up :date', ['date' => $post->published_at->setTimezone($timezone)->format('j/n/Y H:i')]) : null);
                            @endphp
                            <li wire:key="site-post-{{ $post->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div class="flex min-w-0 items-center gap-3">
                                    @if ($post->imageUrl()) <img src="{{ $post->imageUrl() }}" alt="" class="size-10 rounded-lg object-cover"> @endif
                                    <div class="min-w-0">
                                        <p @class(['text-sm text-krikkit-fg', 'opacity-60' => $state !== null])>{{ $post->title }}</p>
                                        <p class="text-[12px] text-krikkit-muted">{{ $state ?? $post->dateLabel($timezone) }}</p>
                                    </div>
                                </div>
                                <div class="flex gap-1">
                                    <button type="button" wire:click="edit({{ $post->id }})" class="{{ $small }}">{{ __('studio.Edit') }}</button>
                                    <button type="button" wire:click="delete({{ $post->id }})" wire:confirm="{{ __('studio.Delete this post? It goes off the site at once.') }}" class="{{ $danger }}">{{ __('studio.Delete') }}</button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section class="rounded-xl border border-krikkit-line p-4">
                <h2 class="text-base font-semibold text-krikkit-fg">{{ $editingId ? __('studio.Edit post') : __('studio.Write a post') }}</h2>
                <form wire:submit="save" class="mt-3 grid gap-3">
                    <krikkit:field :label="__('studio.Title')">
                        <krikkit:input wire:model="form.title" :invalid="$errors->has('form.title')" />
                        @error('form.title') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <krikkit:field :label="__('studio.Short summary (shown on the list)')">
                        <krikkit:textarea wire:model="form.summary" rows="2" />
                        @error('form.summary') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <krikkit:field :label="__('studio.Article')">
                        <krikkit:textarea wire:model="form.body" rows="10" :placeholder="__('studio.Leave an empty line between paragraphs.')" :invalid="$errors->has('form.body')" />
                        @error('form.body') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <krikkit:field :label="__('studio.Picture (optional)')">
                        <input type="file" accept="image/*" wire:model="image" class="text-sm text-krikkit-fg">
                        @error('image') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <div class="flex flex-wrap items-end gap-4">
                        <krikkit:switch wire:model.live="form.publish" :label="__('studio.Show on the site')" />
                        @if ($form['publish'] ?? false)
                            <krikkit:field :label="__('studio.From (optional)')">
                                <krikkit:input type="datetime-local" wire:model="form.publish_on" />
                            </krikkit:field>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <krikkit:button type="submit" size="sm">{{ $editingId ? __('studio.Save post') : __('studio.Add post') }}</krikkit:button>
                        @if ($editingId)
                            <krikkit:button type="button" size="sm" variant="ghost" wire:click="cancelEdit">{{ __('studio.Cancel') }}</krikkit:button>
                        @endif
                    </div>
                </form>
            </section>
        </div>
    </section>
</x-studio.frame>
