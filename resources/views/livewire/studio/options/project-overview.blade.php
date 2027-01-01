@php
    $baht = fn (int $satang) => '฿'.number_format($satang / 100, $satang % 100 ? 2 : 0);
    $tabClass = fn (bool $on) => $on ? 'kd-tab is-on' : 'kd-tab';
    $orderLabel = ['awaiting_payment' => __('studio.Waiting for payment'), 'paid' => __('studio.Paid'), 'shipped' => __('studio.Shipped'), 'cancelled' => __('studio.Cancelled')];
    $bookingLabel = ['pending' => __('studio.Waiting for you'), 'confirmed' => __('studio.Confirmed'), 'attended' => __('studio.Came'), 'no_show' => __('studio.Did not come'), 'cancelled' => __('studio.Cancelled')];
    $card = 'kd-card';
@endphp
<x-studio.frame :user="$user" :site="$site" :plan-title="$planTitle" :pack-offer="$packOffer">
    <section class="kd-head">
        <div class="kd-head-row">
            <div class="min-w-0">
                <h1 class="kd-title">{{ __('studio.Site overview') }}</h1>
                <p class="kd-sub">{{ $project->title ?: __('studio.Untitled') }}</p>
            </div>
            <a href="{{ route('projects') }}" class="kd-back"><span aria-hidden="true">←</span> {{ __('studio.Projects') }}</a>
        </div>
        <div class="kd-tabs">
            @foreach (['today' => __('studio.Today'), '7d' => __('studio.Last 7 days'), '30d' => __('studio.Last 30 days'), 'custom' => __('studio.Choose dates')] as $value => $label)
                <button type="button" wire:click="$set('range', '{{ $value }}')" class="{{ $tabClass($range === $value) }}">{{ $label }}</button>
            @endforeach
            @if ($range === 'custom')
                <input type="date" wire:model.live="from" class="kd-input ml-2" aria-label="{{ __('studio.From') }}">
                <span class="text-krikkit-muted">–</span>
                <input type="date" wire:model.live="to" class="kd-input" aria-label="{{ __('studio.To') }}">
            @endif
        </div>
        @error('from') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
        @error('to') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
    </section>

    @if ($summary)
        <div class="kd-body grid gap-4 lg:grid-cols-3">
            <section class="{{ $card }}">
                <p class="kd-stat-label">{{ __('studio.Sales received') }}</p>
                <p class="kd-stat-value">{{ $baht($summary['sales_satang']) }}</p>
                <p class="kd-stat-foot">
                    {{ __('studio.:count paid orders', ['count' => $summary['paid_orders']]) }} ·
                    {{ __('studio.Previous period :amount', ['amount' => $baht($summary['previous_sales_satang'])]) }}
                </p>
            </section>
            <section class="{{ $card }}">
                <p class="kd-stat-label">{{ __('studio.Orders placed') }}</p>
                <p class="kd-stat-value">{{ array_sum($summary['orders_by_status']) }}</p>
                <p class="kd-stat-foot">{{ collect($summary['orders_by_status'])->map(fn ($n, $s) => ($orderLabel[$s] ?? $s).' '.$n)->implode(' · ') ?: __('studio.None') }}</p>
            </section>
            <section class="{{ $card }}">
                <p class="kd-stat-label">{{ __('studio.Bookings and messages') }}</p>
                <p class="kd-stat-value">{{ array_sum($summary['bookings_by_status']) }} <span class="text-sm font-normal text-krikkit-muted">{{ __('studio.bookings') }}</span> · {{ $summary['messages'] }} <span class="text-sm font-normal text-krikkit-muted">{{ __('studio.messages') }}</span></p>
                <p class="kd-stat-foot">{{ collect($summary['bookings_by_status'])->map(fn ($n, $s) => ($bookingLabel[$s] ?? $s).' '.$n)->implode(' · ') ?: __('studio.None') }}</p>
            </section>

            <section class="{{ $card }} lg:col-span-2">
                <h2 class="kd-card-title">{{ __('studio.Sales by day') }}</h2>
                <div class="mt-3 flex h-40 items-end gap-1 overflow-x-auto" role="img" aria-label="{{ __('studio.Sales by day') }}">
                    @foreach ($summary['daily_sales'] as $day)
                        <div class="flex min-w-[14px] flex-1 flex-col items-center justify-end gap-1" title="{{ $day['date'] }} · {{ $baht($day['satang']) }}">
                            <div class="kd-bar" style="height: {{ max(2, (int) round($day['satang'] / $maxDaily * 140)) }}px"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1 flex justify-between text-[11px] text-krikkit-muted">
                    <span>{{ $summary['from'] }}</span><span>{{ $summary['to'] }}</span>
                </div>
            </section>
            <section class="{{ $card }}">
                <h2 class="kd-card-title">{{ __('studio.Best sellers') }}</h2>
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
                <h2 class="kd-card-title">{{ __('studio.Download for Excel') }}</h2>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (['orders' => __('studio.Orders'), 'bookings' => __('studio.Bookings'), 'messages' => __('studio.Form inbox')] as $kind => $label)
                        <a href="{{ route('projects.reports.csv', ['project' => $project, 'kind' => $kind, 'from' => $summary['from'], 'to' => $summary['to']]) }}" class="kd-btn">{{ $label }} (CSV)</a>
                    @endforeach
                </div>
            </section>
        </div>
    @endif
</x-studio.frame>
