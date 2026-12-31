@php
    $baht = fn (int $satang) => '฿'.number_format($satang / 100, $satang % 100 ? 2 : 0);
    $tabClass = fn (bool $on) => $on
        ? 'rounded-lg bg-krikkit-soft px-3 py-1.5 text-sm font-medium text-krikkit-fg'
        : 'cursor-pointer rounded-lg px-3 py-1.5 text-sm text-krikkit-fg-soft hover:bg-krikkit-soft';
    $orderLabel = ['awaiting_payment' => __('studio.Waiting for payment'), 'paid' => __('studio.Paid'), 'shipped' => __('studio.Shipped'), 'cancelled' => __('studio.Cancelled')];
    $bookingLabel = ['pending' => __('studio.Waiting for you'), 'confirmed' => __('studio.Confirmed'), 'attended' => __('studio.Came'), 'no_show' => __('studio.Did not come'), 'cancelled' => __('studio.Cancelled')];
    $card = 'rounded-xl border border-krikkit-line p-4';
@endphp
<x-studio.frame :user="$user" :site="$site" :plan-title="$planTitle" :pack-offer="$packOffer">
    <section class="px-4 pb-4 pt-8 sm:px-6 sm:pt-10 lg:px-10">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight text-krikkit-fg sm:text-3xl">{{ __('studio.Site overview') }}</h1>
                <p class="mt-1 text-sm text-krikkit-muted">{{ $project->title ?: __('studio.Untitled') }}</p>
            </div>
            <krikkit:button href="{{ route('projects') }}" size="sm" variant="ghost">{{ __('studio.Projects') }}</krikkit:button>
        </div>
        <div class="mt-5 flex flex-wrap items-center gap-1">
            @foreach (['today' => __('studio.Today'), '7d' => __('studio.Last 7 days'), '30d' => __('studio.Last 30 days'), 'custom' => __('studio.Choose dates')] as $value => $label)
                <button type="button" wire:click="$set('range', '{{ $value }}')" class="{{ $tabClass($range === $value) }}">{{ $label }}</button>
            @endforeach
            @if ($range === 'custom')
                <input type="date" wire:model.live="from" class="ml-2 h-9 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-sm text-krikkit-fg" aria-label="{{ __('studio.From') }}">
                <span class="text-krikkit-muted">–</span>
                <input type="date" wire:model.live="to" class="h-9 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-sm text-krikkit-fg" aria-label="{{ __('studio.To') }}">
            @endif
        </div>
        @error('from') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
        @error('to') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
    </section>

    @if ($summary)
        <div class="grid gap-4 px-4 pb-10 sm:px-6 lg:grid-cols-3 lg:px-10">
            <section class="{{ $card }}">
                <p class="text-[13px] text-krikkit-muted">{{ __('studio.Sales received') }}</p>
                <p class="mt-1 text-2xl font-semibold text-krikkit-fg">{{ $baht($summary['sales_satang']) }}</p>
                <p class="mt-1 text-[12px] text-krikkit-muted">
                    {{ __('studio.:count paid orders', ['count' => $summary['paid_orders']]) }} ·
                    {{ __('studio.Previous period :amount', ['amount' => $baht($summary['previous_sales_satang'])]) }}
                </p>
            </section>
            <section class="{{ $card }}">
                <p class="text-[13px] text-krikkit-muted">{{ __('studio.Orders placed') }}</p>
                <p class="mt-1 text-2xl font-semibold text-krikkit-fg">{{ array_sum($summary['orders_by_status']) }}</p>
                <p class="mt-1 text-[12px] text-krikkit-muted">{{ collect($summary['orders_by_status'])->map(fn ($n, $s) => ($orderLabel[$s] ?? $s).' '.$n)->implode(' · ') ?: __('studio.None') }}</p>
            </section>
            <section class="{{ $card }}">
                <p class="text-[13px] text-krikkit-muted">{{ __('studio.Bookings and messages') }}</p>
                <p class="mt-1 text-2xl font-semibold text-krikkit-fg">{{ array_sum($summary['bookings_by_status']) }} <span class="text-sm font-normal text-krikkit-muted">{{ __('studio.bookings') }}</span> · {{ $summary['messages'] }} <span class="text-sm font-normal text-krikkit-muted">{{ __('studio.messages') }}</span></p>
                <p class="mt-1 text-[12px] text-krikkit-muted">{{ collect($summary['bookings_by_status'])->map(fn ($n, $s) => ($bookingLabel[$s] ?? $s).' '.$n)->implode(' · ') ?: __('studio.None') }}</p>
            </section>

            @php $deposits = $summary['deposits']; @endphp
            @if ($deposits['asks_for_deposits'] || $deposits['received'] > 0 || $deposits['to_check'] > 0)
                <section class="{{ $card }}">
                    <p class="text-[13px] text-krikkit-muted">{{ __('studio.Booking deposits received') }}</p>
                    <p class="mt-1 text-2xl font-semibold text-krikkit-fg">{{ $baht($deposits['received_satang']) }}</p>
                    <p class="mt-1 text-[12px] text-krikkit-muted">
                        {{ __('studio.:count deposits paid', ['count' => $deposits['received']]) }} ·
                        {{ __('studio.Previous period :amount', ['amount' => $baht($deposits['previous_received_satang'])]) }}
                    </p>
                    @if ($deposits['waiting'] > 0)
                        <p class="mt-1 text-[12px] text-krikkit-muted">{{ __('studio.:count bookings still owe :amount in deposits', ['count' => $deposits['waiting'], 'amount' => $baht($deposits['waiting_satang'])]) }}</p>
                    @endif
                    @if ($deposits['to_check'] > 0)
                        <p class="mt-1 text-[12px] text-amber-700 dark:text-amber-300">{{ __('studio.:count deposits (:amount) were paid late or for the wrong amount: check them in Stripe', ['count' => $deposits['to_check'], 'amount' => $baht($deposits['to_check_satang'])]) }}</p>
                    @endif
                </section>
            @endif

            <section class="{{ $card }} lg:col-span-2">
                <h2 class="text-sm font-semibold text-krikkit-fg">{{ __('studio.Sales by day') }}</h2>
                <div class="mt-3 flex h-40 items-end gap-1 overflow-x-auto" role="img" aria-label="{{ __('studio.Sales by day') }}">
                    @foreach ($summary['daily_sales'] as $day)
                        <div class="flex min-w-[14px] flex-1 flex-col items-center justify-end gap-1" title="{{ $day['date'] }} · {{ $baht($day['satang']) }}">
                            <div class="w-full rounded-t bg-krikkit-fg/70" style="height: {{ max(2, (int) round($day['satang'] / $maxDaily * 140)) }}px"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1 flex justify-between text-[11px] text-krikkit-muted">
                    <span>{{ $summary['from'] }}</span><span>{{ $summary['to'] }}</span>
                </div>
            </section>
            <section class="{{ $card }}">
                <h2 class="text-sm font-semibold text-krikkit-fg">{{ __('studio.Best sellers') }}</h2>
                @if ($summary['top_products'] === [])
                    <p class="mt-2 text-[13px] text-krikkit-muted">{{ __('studio.No sales in this period') }}</p>
                @else
                    <ol class="mt-2 flex flex-col gap-1 text-sm text-krikkit-fg">
                        @foreach ($summary['top_products'] as $product)
                            <li class="flex justify-between gap-2"><span class="truncate">{{ $product['name'] }} × {{ $product['qty'] }}</span><span class="text-krikkit-muted">{{ $baht($product['satang']) }}</span></li>
                        @endforeach
                    </ol>
                @endif
            </section>

            <section class="{{ $card }} lg:col-span-3">
                <h2 class="text-sm font-semibold text-krikkit-fg">{{ __('studio.Download for Excel') }}</h2>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (['orders' => __('studio.Orders'), 'bookings' => __('studio.Bookings'), 'messages' => __('studio.Form inbox')] as $kind => $label)
                        <a href="{{ route('projects.reports.csv', ['project' => $project, 'kind' => $kind, 'from' => $summary['from'], 'to' => $summary['to']]) }}" class="rounded-lg border border-krikkit-line px-3 py-1.5 text-sm text-krikkit-fg hover:bg-krikkit-soft">{{ $label }} (CSV)</a>
                    @endforeach
                </div>
            </section>
        </div>
    @endif
</x-studio.frame>
