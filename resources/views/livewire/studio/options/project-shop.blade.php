@php
    $tabClass = fn (bool $on) => $on
        ? 'rounded-lg bg-krikkit-soft px-3 py-1.5 text-sm font-medium text-krikkit-fg'
        : 'cursor-pointer rounded-lg px-3 py-1.5 text-sm text-krikkit-fg-soft hover:bg-krikkit-soft';
    $statusLabel = [
        'awaiting_payment' => __('studio.Waiting for payment'), 'paid' => __('studio.Paid'),
        'shipped' => __('studio.Shipped'), 'cancelled' => __('studio.Cancelled'),
    ];
    $small = 'cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-krikkit-fg-soft hover:bg-krikkit-soft';
    $danger = 'cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/40';
    $baht = fn (int $satang) => '฿'.number_format($satang / 100, $satang % 100 ? 2 : 0);
    $filters = ['open' => __('studio.To do'), 'awaiting_payment' => __('studio.Waiting for payment'), 'paid' => __('studio.Paid'), 'shipped' => __('studio.Shipped'), 'cancelled' => __('studio.Cancelled'), 'all' => __('studio.All')];
@endphp
<x-studio.frame :user="$user" :site="$site" :plan-title="$planTitle" :pack-offer="$packOffer">
    <section class="px-4 pb-4 pt-8 sm:px-6 sm:pt-10 lg:px-10">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight text-krikkit-fg sm:text-3xl">{{ __('studio.Shop') }}</h1>
                <p class="mt-1 text-sm text-krikkit-muted">
                    {{ $project->title ?: __('studio.Untitled') }}
                    @if (($counts['paid'] ?? 0) > 0) · {{ __('studio.:count paid orders to ship', ['count' => $counts['paid']]) }} @endif
                </p>
            </div>
            <krikkit:button href="{{ route('projects') }}" size="sm" variant="ghost">{{ __('studio.Projects') }}</krikkit:button>
        </div>
        <nav class="mt-5 flex gap-1" aria-label="{{ __('studio.Shop') }}">
            <button type="button" wire:click="$set('tab', 'orders')" class="{{ $tabClass($tab === 'orders') }}">{{ __('studio.Orders') }}</button>
            <button type="button" wire:click="$set('tab', 'products')" class="{{ $tabClass($tab === 'products') }}">{{ __('studio.Products') }}</button>
            <button type="button" wire:click="$set('tab', 'codes')" class="{{ $tabClass($tab === 'codes') }}">{{ __('studio.Discount codes') }}</button>
            <button type="button" wire:click="$set('tab', 'settings')" class="{{ $tabClass($tab === 'settings') }}">{{ __('studio.Shipping and orders') }}</button>
        </nav>
        @if ($products->where('active', true)->isEmpty())
            <p class="mt-4 rounded-xl border border-krikkit-line bg-krikkit-surface p-3 text-sm text-krikkit-fg-soft">
                {{ __('studio.Add a product, then buyers can order it from the products section on your site.') }}
            </p>
        @endif
    </section>

    <div class="px-4 pb-10 sm:px-6 lg:px-10">
        @if ($tab === 'orders')
            <div class="mb-4 flex flex-wrap gap-1">
                @foreach ($filters as $value => $label)
                    <button type="button" wire:click="$set('statusFilter', '{{ $value }}')" class="{{ $tabClass($statusFilter === $value) }}">
                        {{ $label }}
                        @if ($value !== 'open' && $value !== 'all' && ($counts[$value] ?? 0) > 0) <span class="text-krikkit-muted">({{ $counts[$value] }})</span> @endif
                    </button>
                @endforeach
            </div>
            @if ($orders->isEmpty())
                <krikkit:empty :title="__('studio.No orders here')" :copy="__('studio.Orders buyers place on your site appear here.')" />
            @else
                <div class="flex flex-col gap-3">
                    @foreach ($orders as $order)
                        <article wire:key="shop-order-{{ $order->id }}" class="rounded-xl border border-krikkit-line p-4">
                            <header class="flex flex-wrap items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-krikkit-fg">
                                        {{ $order->number }} · {{ $baht($order->total_satang) }}
                                        <span class="ml-1 rounded-full bg-krikkit-soft px-2 py-0.5 text-[11px] text-krikkit-fg">{{ $statusLabel[$order->status] ?? $order->status }}</span>
                                    </p>
                                    <p class="text-[11px] text-krikkit-muted">
                                        {{ $order->created_at?->timezone('Asia/Bangkok')->format('j M Y H:i') }}
                                        @if ($order->status === 'awaiting_payment' && $order->expires_at) · {{ __('studio.Stock held until :time', ['time' => $order->expires_at->timezone('Asia/Bangkok')->format('j M H:i')]) }} @endif
                                        @if ($order->status === 'cancelled' && $order->cancel_reason === 'expired') · {{ __('studio.Not paid in time') }} @endif
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-1">
                                    @if ($order->status === 'awaiting_payment')
                                        <button type="button" wire:click="markPaid({{ $order->id }})" class="{{ $small }}">{{ __('studio.Mark as paid') }}</button>
                                    @endif
                                    @if ($order->status === 'paid')
                                        <input type="text" wire:model="tracking.{{ $order->id }}" maxlength="80" placeholder="{{ __('studio.Tracking number') }}" class="h-8 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-[13px] text-krikkit-fg">
                                        <button type="button" wire:click="markShipped({{ $order->id }})" class="{{ $small }}">{{ __('studio.Mark as shipped') }}</button>
                                    @endif
                                    @if (in_array($order->status, ['awaiting_payment', 'paid'], true))
                                        <button type="button" wire:click="cancelOrder({{ $order->id }})" wire:confirm="{{ __('studio.Cancel this order? Its stock goes back on sale.') }}" class="{{ $danger }}">{{ __('studio.Cancel order') }}</button>
                                    @endif
                                </div>
                            </header>
                            @error('order.'.$order->id) <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                            @php $payment = $order->payments->last(); @endphp
                            @if ($payment && $payment->status === 'pending_review')
                                <div class="mt-3 flex flex-wrap items-center gap-2 rounded-lg border border-krikkit-fg/30 bg-krikkit-surface p-3 text-sm text-krikkit-fg">
                                    <span>{{ __('studio.Check slip') }}: {{ __('studio.the buyer sent a transfer slip for :amount. Check the money is in your account first.', ['amount' => $baht($payment->amount_satang)]) }}</span>
                                    <a href="{{ route('projects.shop.slip', [$project, $payment]) }}" target="_blank" rel="noopener" class="underline">{{ __('studio.Open slip') }}</a>
                                    <button type="button" wire:click="acceptSlip({{ $payment->id }})" class="{{ $small }}">{{ __('studio.Money received') }}</button>
                                    <button type="button" wire:click="rejectSlip({{ $payment->id }})" wire:confirm="{{ __('studio.Turn down this slip? The buyer can send another one.') }}" class="{{ $danger }}">{{ __('studio.Turn down') }}</button>
                                </div>
                            @elseif ($payment && $payment->status === 'rejected' && $order->status === 'awaiting_payment')
                                <p class="mt-2 text-[12px] text-krikkit-muted">{{ __('studio.You turned down the last slip. Waiting for a new one.') }}</p>
                            @endif
                            @php $stripePaid = $order->payments->first(fn ($p) => $p->method === 'stripe' && in_array($p->status, ['paid', 'paid_late', 'mismatch'], true)); @endphp
                            @if ($stripePaid && $stripePaid->status === 'paid')
                                <p class="mt-2 text-[12px] text-krikkit-muted">{{ __('studio.Paid through Stripe. Stripe confirmed the money, so there is no slip to check.') }}</p>
                            @elseif ($stripePaid)
                                <p class="mt-2 rounded-lg border border-amber-300 bg-amber-50 p-2 text-[13px] text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-100">
                                    {{ $stripePaid->status === 'paid_late'
                                        ? __('studio.Stripe took :amount after this order was cancelled. Refund it in Stripe, or contact the buyer.', ['amount' => $baht($stripePaid->amount_satang)])
                                        : __('studio.Stripe reported a different amount from this order, so it was not marked paid. Check the payment in Stripe.') }}
                                </p>
                            @endif
                            <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                <ul class="text-sm text-krikkit-fg">
                                    @foreach ($order->items as $item)
                                        <li>{{ $item->name }}@if ($item->choice) ({{ $item->choice }})@endif × {{ $item->qty }} <span class="text-krikkit-muted">{{ $baht($item->unit_price_satang * $item->qty) }}</span></li>
                                    @endforeach
                                    @if ($order->discount_satang > 0)
                                        <li class="text-krikkit-muted">{{ __('studio.Discount') }} {{ $order->discount_code }} −{{ $baht($order->discount_satang) }}</li>
                                    @endif
                                    <li class="text-krikkit-muted">{{ __('studio.Shipping') }} {{ $baht($order->shipping_satang) }}</li>
                                </ul>
                                <div class="text-sm text-krikkit-fg">
                                    <p>{{ $order->customer['name'] ?? '' }} · <a class="underline" href="tel:{{ preg_replace('/[^0-9+]/', '', $order->customer['phone'] ?? '') }}">{{ $order->customer['phone'] ?? '' }}</a>@if (! empty($order->customer['email'])) · {{ $order->customer['email'] }} @endif</p>
                                    <p class="whitespace-pre-line text-krikkit-fg-soft">{{ $order->shipping_address }}</p>
                                    @if ($order->note) <p class="mt-1 whitespace-pre-line text-[13px] text-krikkit-muted">{{ $order->note }}</p> @endif
                                    @if ($order->tracking_number) <p class="mt-1 text-[13px]">{{ __('studio.Tracking number') }}: {{ $order->tracking_number }}</p> @endif
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="mt-6">{{ $orders->links() }}</div>
            @endif
        @elseif ($tab === 'products')
            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-xl border border-krikkit-line p-4">
                    <h2 class="text-base font-semibold text-krikkit-fg">{{ __('studio.Products') }}</h2>
                    @if ($products->isEmpty())
                        <p class="mt-2 text-[13px] text-krikkit-muted">{{ __('studio.No products yet') }}</p>
                    @else
                        <ul class="mt-3 flex flex-col divide-y divide-krikkit-line">
                            @foreach ($products as $product)
                                <li wire:key="shop-product-{{ $product->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <div class="flex min-w-0 items-center gap-3">
                                        @if ($product->imageUrl())
                                            <img src="{{ $product->imageUrl() }}" alt="" class="size-10 rounded-lg object-cover">
                                        @endif
                                        <div class="min-w-0">
                                            <p @class(['text-sm text-krikkit-fg', 'opacity-60' => ! $product->active])>
                                                {{ $product->name }} · {{ $baht($product->price_satang) }}
                                                @unless ($product->active) <span class="ml-1 text-[11px] text-krikkit-muted">({{ __('studio.Not on sale') }})</span> @endunless
                                            </p>
                                            <p class="text-[12px] text-krikkit-muted">
                                                @if ($product->category) {{ $product->category }} · @endif
                                                {{ $product->stock === null ? __('studio.No stock limit') : __('studio.:count left', ['count' => $product->stock]) }}
                                                @php $lowest = $product->tracksChoices() ? min($product->choiceStockView()) : $product->stock; @endphp
                                                @if ($lowest !== null && $settingsForm['low_stock_at'] !== '' && $lowest <= (int) $settingsForm['low_stock_at'])
                                                    <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] text-amber-800 dark:bg-amber-950/50 dark:text-amber-200">{{ $product->stock === 0 ? __('studio.Sold out') : ($lowest === 0 ? __('studio.Some choices sold out') : __('studio.Running low')) }}</span>
                                                @endif
                                                @if ($product->options) · {{ collect($product->options)->map(fn ($o) => $o['name'].': '.implode(', ', $o['values']))->implode(' · ') }} @endif
                                            </p>
                                            @if ($product->tracksChoices())
                                                <p class="text-[12px] text-krikkit-muted">{{ __('studio.Stock per choice') }}: {{ collect($product->choiceStockView())->map(fn ($left, $choice) => $choice.' '.$left)->implode(' · ') }}</p>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="flex gap-1">
                                        <button type="button" wire:click="editProduct({{ $product->id }})" class="{{ $small }}">{{ __('studio.Edit') }}</button>
                                        <button type="button" wire:click="toggleProduct({{ $product->id }})" class="{{ $small }}">{{ $product->active ? __('studio.Stop selling') : __('studio.Sell again') }}</button>
                                        <button type="button" wire:click="deleteProduct({{ $product->id }})" wire:confirm="{{ __('studio.Delete this product? Orders already placed keep their items.') }}" class="{{ $danger }}">{{ __('studio.Delete') }}</button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
                <section class="rounded-xl border border-krikkit-line p-4">
                    <h2 class="text-base font-semibold text-krikkit-fg">{{ $editingProductId ? __('studio.Edit product') : __('studio.Add product') }}</h2>
                    <form wire:submit="saveProduct" class="mt-3 grid gap-3 sm:grid-cols-2">
                        <krikkit:field :label="__('studio.Product name')" class="sm:col-span-2">
                            <krikkit:input wire:model="productForm.name" :invalid="$errors->has('productForm.name')" />
                            @error('productForm.name') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Description (optional)')" class="sm:col-span-2">
                            <krikkit:textarea wire:model="productForm.description" rows="3" />
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Category (optional)')" class="sm:col-span-2">
                            <krikkit:input wire:model="productForm.category" list="shop-categories" :placeholder="__('studio.e.g. Shirts')" :invalid="$errors->has('productForm.category')" />
                            <datalist id="shop-categories">
                                @foreach ($products->pluck('category')->filter()->unique() as $category)
                                    <option value="{{ $category }}"></option>
                                @endforeach
                            </datalist>
                            @error('productForm.category') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Price (baht)')">
                            <krikkit:input type="number" min="0" step="0.01" wire:model="productForm.price" :invalid="$errors->has('productForm.price')" />
                            @error('productForm.price') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        @php $perChoice = ($productForm['per_choice'] ?? false) && $formChoices !== []; @endphp
                        @if ($perChoice)
                            <krikkit:field :label="__('studio.Stock')">
                                <p class="text-sm text-krikkit-muted">{{ __('studio.Total :count, counted per choice below', ['count' => collect($formChoices)->sum(fn ($c) => (int) ($productForm['choice_stock'][$c['key']] ?? 0))]) }}</p>
                            </krikkit:field>
                        @else
                            <krikkit:field :label="__('studio.Stock (empty for no limit)')">
                                <krikkit:input type="number" min="0" wire:model="productForm.stock" :invalid="$errors->has('productForm.stock')" />
                                @error('productForm.stock') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                            </krikkit:field>
                        @endif
                        <krikkit:field :label="__('studio.Choices (optional)')" class="sm:col-span-2">
                            <krikkit:textarea wire:model.blur="productForm.options" rows="2" :placeholder="__('studio.e.g. Size: S, M, L (one kind per line, such as Colour: white, black)')" :invalid="$errors->has('productForm.options')" />
                            @error('productForm.options') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        @if ($formChoices !== [])
                            <div class="sm:col-span-2">
                                <krikkit:switch wire:model.live="productForm.per_choice" :label="__('studio.Count stock for each choice, such as each size and colour')" />
                            </div>
                        @endif
                        @if ($perChoice)
                            <div class="grid gap-2 sm:col-span-2 sm:grid-cols-3">
                                @foreach ($formChoices as $choice)
                                    <div wire:key="choice-stock-{{ $choice['key'] }}">
                                        <krikkit:field :label="$choice['label']">
                                            <krikkit:input type="number" min="0" wire:model.blur="productForm.choice_stock.{{ $choice['key'] }}" :invalid="$errors->has('productForm.choice_stock.'.$choice['key'])" />
                                            @error('productForm.choice_stock.'.$choice['key']) <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                                        </krikkit:field>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        <krikkit:field :label="__('studio.Picture (optional)')" class="sm:col-span-2">
                            <input type="file" accept="image/*" wire:model="productImage" class="text-sm text-krikkit-fg">
                            @error('productImage') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <div class="flex items-end gap-2 sm:col-span-2">
                            <krikkit:button type="submit" size="sm">{{ $editingProductId ? __('studio.Save product') : __('studio.Add product') }}</krikkit:button>
                            @if ($editingProductId)
                                <krikkit:button type="button" size="sm" variant="ghost" wire:click="cancelEditProduct">{{ __('studio.Cancel') }}</krikkit:button>
                            @endif
                        </div>
                    </form>
                </section>
            </div>
        @elseif ($tab === 'codes')
            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-xl border border-krikkit-line p-4">
                    <h2 class="text-base font-semibold text-krikkit-fg">{{ __('studio.Discount codes') }}</h2>
                    @if ($codes->isEmpty())
                        <p class="mt-2 text-[13px] text-krikkit-muted">{{ __('studio.No discount codes yet. Buyers type a code in the cart for money off the goods. Shipping is never discounted.') }}</p>
                    @else
                        <ul class="mt-3 flex flex-col divide-y divide-krikkit-line">
                            @foreach ($codes as $code)
                                @php
                                    $tz = $project->bookingSettingsOrDefault()->timezone;
                                    $state = ! $code->active ? __('studio.Off')
                                        : ($code->ends_at?->isPast() ? __('studio.Ended')
                                        : ($code->starts_at?->isFuture() ? __('studio.Not started')
                                        : ($code->max_uses !== null && $code->used_count >= $code->max_uses ? __('studio.Used up') : null)));
                                @endphp
                                <li wire:key="shop-code-{{ $code->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <div class="min-w-0">
                                        <p @class(['text-sm text-krikkit-fg', 'opacity-60' => $state !== null])>
                                            <span class="font-mono font-medium">{{ $code->code }}</span> · {{ $code->label() }}
                                            @if ($state) <span class="ml-1 text-[11px] text-krikkit-muted">({{ $state }})</span> @endif
                                        </p>
                                        <p class="text-[12px] text-krikkit-muted">
                                            {{ $code->max_uses === null ? __('studio.Used :count times', ['count' => $code->used_count]) : __('studio.Used :count of :max', ['count' => $code->used_count, 'max' => $code->max_uses]) }}
                                            @if ($code->min_subtotal_satang) · {{ __('studio.From :amount', ['amount' => $baht($code->min_subtotal_satang)]) }} @endif
                                            @if ($code->starts_at) · {{ __('studio.Starts :date', ['date' => $code->starts_at->setTimezone($tz)->format('j/n/Y')]) }} @endif
                                            @if ($code->ends_at) · {{ __('studio.Ends :date', ['date' => $code->ends_at->setTimezone($tz)->format('j/n/Y')]) }} @endif
                                        </p>
                                    </div>
                                    <div class="flex gap-1">
                                        <button type="button" wire:click="toggleCode({{ $code->id }})" class="{{ $small }}">{{ $code->active ? __('studio.Turn off') : __('studio.Turn on') }}</button>
                                        <button type="button" wire:click="deleteCode({{ $code->id }})" wire:confirm="{{ __('studio.Delete this code? Orders that used it keep their discount.') }}" class="{{ $danger }}">{{ __('studio.Delete') }}</button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
                <section class="rounded-xl border border-krikkit-line p-4">
                    <h2 class="text-base font-semibold text-krikkit-fg">{{ __('studio.Add a code') }}</h2>
                    <form wire:submit="saveCode" class="mt-3 grid gap-3 sm:grid-cols-2">
                        <krikkit:field :label="__('studio.Code')">
                            <krikkit:input wire:model="codeForm.code" :placeholder="__('studio.e.g. NEWYEAR10')" :invalid="$errors->has('codeForm.code')" />
                            @error('codeForm.code') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Kind')">
                            <select wire:model.live="codeForm.kind" class="h-10 w-full rounded-xl border border-krikkit-line bg-krikkit-surface px-3 text-sm text-krikkit-fg">
                                <option value="percent">{{ __('studio.Percent off') }}</option>
                                <option value="amount">{{ __('studio.Baht off') }}</option>
                            </select>
                        </krikkit:field>
                        <krikkit:field :label="($codeForm['kind'] ?? 'percent') === 'percent' ? __('studio.Discount (%)') : __('studio.Discount (baht)')">
                            <krikkit:input type="number" min="1" :step="($codeForm['kind'] ?? 'percent') === 'percent' ? '1' : '0.01'" wire:model="codeForm.value" :invalid="$errors->has('codeForm.value')" />
                            @error('codeForm.value') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Minimum spend (baht, optional)')">
                            <krikkit:input type="number" min="0" step="0.01" wire:model="codeForm.min_subtotal" :invalid="$errors->has('codeForm.min_subtotal')" />
                            @error('codeForm.min_subtotal') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Use limit (optional)')">
                            <krikkit:input type="number" min="1" wire:model="codeForm.max_uses" :invalid="$errors->has('codeForm.max_uses')" />
                            @error('codeForm.max_uses') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <div></div>
                        <krikkit:field :label="__('studio.Starts (optional)')">
                            <krikkit:input type="date" wire:model="codeForm.starts_on" :invalid="$errors->has('codeForm.starts_on')" />
                            @error('codeForm.starts_on') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Last day (optional)')">
                            <krikkit:input type="date" wire:model="codeForm.ends_on" :invalid="$errors->has('codeForm.ends_on')" />
                            @error('codeForm.ends_on') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <div class="sm:col-span-2">
                            <krikkit:button type="submit" size="sm">{{ __('studio.Add code') }}</krikkit:button>
                        </div>
                    </form>
                </section>
            </div>
        @else
            <section class="max-w-2xl rounded-xl border border-krikkit-line p-4">
                <form wire:submit="saveSettings" class="grid gap-3 sm:grid-cols-2">
                    <krikkit:field :label="__('studio.Shipping fee (baht)')">
                        <krikkit:input type="number" min="0" step="0.01" wire:model="settingsForm.shipping_fee" :invalid="$errors->has('settingsForm.shipping_fee')" />
                        @error('settingsForm.shipping_fee') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <krikkit:field :label="__('studio.Free shipping from (baht)')">
                        <krikkit:input type="number" min="0" step="0.01" wire:model="settingsForm.free_shipping_over" :placeholder="__('studio.Leave empty for never')" :invalid="$errors->has('settingsForm.free_shipping_over')" />
                        @error('settingsForm.free_shipping_over') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <krikkit:field :label="__('studio.Hold stock for unpaid orders (hours)')">
                        <krikkit:input type="number" min="1" max="720" wire:model="settingsForm.order_hold_hours" :invalid="$errors->has('settingsForm.order_hold_hours')" />
                        @error('settingsForm.order_hold_hours') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <krikkit:field :label="__('studio.Email me when stock falls to (empty for never)')">
                        <krikkit:input type="number" min="0" max="10000" wire:model="settingsForm.low_stock_at" :invalid="$errors->has('settingsForm.low_stock_at')" />
                        @error('settingsForm.low_stock_at') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <div class="flex items-end">
                        <krikkit:switch wire:model="settingsForm.accept_orders" :label="__('studio.Take new orders')" />
                    </div>
                    <h3 class="mt-2 text-sm font-semibold text-krikkit-fg sm:col-span-2">{{ __('studio.PromptPay') }}</h3>
                    <p class="-mt-2 text-[13px] text-krikkit-muted sm:col-span-2">{{ __('studio.Buyers see a QR code for the order total and send you their transfer slip. Money goes straight to your account.') }}</p>
                    <krikkit:field :label="__('studio.PromptPay number type')">
                        <select wire:model="settingsForm.promptpay_type" class="h-10 w-full rounded-xl border border-krikkit-line bg-krikkit-surface px-3 text-sm text-krikkit-fg">
                            <option value="phone">{{ __('studio.Phone number') }}</option>
                            <option value="national_id">{{ __('studio.ID card or tax number') }}</option>
                            <option value="ewallet">{{ __('studio.E-wallet') }}</option>
                        </select>
                    </krikkit:field>
                    <krikkit:field :label="__('studio.PromptPay number (empty to switch off)')">
                        <krikkit:input wire:model="settingsForm.promptpay_id" inputmode="numeric" :invalid="$errors->has('settingsForm.promptpay_id')" />
                        @error('settingsForm.promptpay_id') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <krikkit:field :label="__('studio.Account name buyers see')" class="sm:col-span-2">
                        <krikkit:input wire:model="settingsForm.promptpay_name" maxlength="120" />
                    </krikkit:field>
                    <div class="flex items-center gap-3 sm:col-span-2">
                        <krikkit:button type="submit" size="sm">{{ __('studio.Save') }}</krikkit:button>
                        <span x-data="{ shown: false }" x-on:shop-settings-saved.window="shown = true; setTimeout(() => shown = false, 2500)" x-show="shown" x-cloak class="text-[13px] text-krikkit-muted">{{ __('studio.Saved') }}</span>
                    </div>
                </form>
            </section>
            @php $shopSettings = $project->shopSettingsOrDefault(); @endphp
            <section class="mt-6 max-w-3xl rounded-xl border border-krikkit-line p-4">
                <h2 class="text-base font-semibold text-krikkit-fg">{{ __('studio.Card and PromptPay through Stripe') }}</h2>
                <p class="mt-1 text-[13px] text-krikkit-muted">{{ __('studio.Buyers pay on Stripe with a card or PromptPay, and orders are marked paid by themselves. The money goes to your own Stripe account, and Stripe charges its own fees.') }}</p>
                @if ($shopSettings->stripe_secret_key)
                    <p class="mt-3 text-sm text-krikkit-fg">
                        {{ $stripeAccount ? __('studio.Connected to :name.', ['name' => $stripeAccount]) : __('studio.A key is saved.') }}
                        @if ($shopSettings->stripeIsTestMode()) <span class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] text-amber-800 dark:bg-amber-950/50 dark:text-amber-200">{{ __('studio.Test mode: no real money moves') }}</span> @endif
                        {{ $shopSettings->stripe_enabled ? '' : '· '.__('studio.Turned off on the site') }}
                    </p>
                @endif
                <ol class="mt-3 list-decimal space-y-1 pl-5 text-[13px] text-krikkit-fg-soft">
                    <li>{{ __('studio.In Stripe, turn on PromptPay under Settings, Payment methods.') }}</li>
                    <li>{{ __('studio.Under Developers, Webhooks, add this address and pick the events checkout.session.completed, checkout.session.async_payment_succeeded and checkout.session.async_payment_failed:') }}
                        <code class="mt-1 block select-all break-all rounded bg-krikkit-soft px-2 py-1 text-[12px] text-krikkit-fg">{{ route('site-stripe.webhook', $project) }}</code></li>
                    <li>{{ __('studio.Paste the webhook signing secret and your secret key below. Start with test keys (sk_test_) and try an order.') }}</li>
                </ol>
                <form wire:submit="saveStripe" class="mt-3 grid gap-3 sm:grid-cols-2">
                    <krikkit:field :label="__('studio.Stripe secret key')">
                        <krikkit:input type="password" autocomplete="off" wire:model="stripeForm.secret_key" :placeholder="$shopSettings->stripe_secret_key ? __('studio.Saved. Leave empty to keep it.') : 'sk_test_...'" :invalid="$errors->has('stripeForm.secret_key')" />
                        @error('stripeForm.secret_key') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <krikkit:field :label="__('studio.Webhook signing secret')">
                        <krikkit:input type="password" autocomplete="off" wire:model="stripeForm.webhook_secret" :placeholder="$shopSettings->stripe_webhook_secret ? __('studio.Saved. Leave empty to keep it.') : 'whsec_...'" :invalid="$errors->has('stripeForm.webhook_secret')" />
                        @error('stripeForm.webhook_secret') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                    </krikkit:field>
                    <div class="sm:col-span-2">
                        <krikkit:switch wire:model="stripeForm.enabled" :label="__('studio.Offer card and PromptPay through Stripe on the site')" />
                    </div>
                    <div class="flex flex-wrap items-center gap-2 sm:col-span-2">
                        <krikkit:button type="submit" size="sm">{{ __('studio.Check and save') }}</krikkit:button>
                        @if ($shopSettings->stripe_secret_key)
                            <button type="button" wire:click="removeStripe" wire:confirm="{{ __('studio.Remove the Stripe keys? The site goes back to slips only.') }}" class="{{ $danger }}">{{ __('studio.Remove keys') }}</button>
                        @endif
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-studio.frame>
