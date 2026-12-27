@php
    $tabClass = fn (bool $on) => $on
        ? 'rounded-lg bg-krikkit-soft px-3 py-1.5 text-sm font-medium text-krikkit-fg'
        : 'cursor-pointer rounded-lg px-3 py-1.5 text-sm text-krikkit-fg-soft hover:bg-krikkit-soft';
    $statusLabel = [
        'awaiting_deposit' => __('studio.Waiting for deposit'), 'pending' => __('studio.Waiting for you'), 'confirmed' => __('studio.Confirmed'), 'attended' => __('studio.Came'),
        'no_show' => __('studio.Did not come'), 'cancelled' => __('studio.Cancelled'),
    ];
    $small = 'cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-krikkit-fg-soft hover:bg-krikkit-soft';
    $selectClass = 'h-10 w-full rounded-xl border border-krikkit-line bg-krikkit-surface px-3 text-sm text-krikkit-fg';
@endphp
<x-studio.frame :user="$user" :site="$site" :plan-title="$planTitle" :pack-offer="$packOffer">
    <section class="px-4 pb-4 pt-8 sm:px-6 sm:pt-10 lg:px-10">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight text-krikkit-fg sm:text-3xl">{{ __('studio.Bookings') }}</h1>
                <p class="mt-1 text-sm text-krikkit-muted">
                    {{ $project->title ?: __('studio.Untitled') }}
                    @if ($pending > 0) · {{ __('studio.:count waiting for you', ['count' => $pending]) }} @endif
                </p>
            </div>
            <krikkit:button href="{{ route('projects') }}" size="sm" variant="ghost">{{ __('studio.Projects') }}</krikkit:button>
        </div>
        <nav class="mt-5 flex gap-1" aria-label="{{ __('studio.Bookings') }}">
            <button type="button" wire:click="$set('tab', 'schedule')" class="{{ $tabClass($tab === 'schedule') }}">{{ __('studio.Schedule') }}</button>
            <button type="button" wire:click="$set('tab', 'setup')" class="{{ $tabClass($tab === 'setup') }}">{{ __('studio.Services and hours') }}</button>
        </nav>
        @unless ($ready)
            <p class="mt-4 rounded-xl border border-krikkit-line bg-krikkit-surface p-3 text-sm text-krikkit-fg-soft">
                {{ __('studio.Add at least one service and your opening hours, then visitors can book from the booking section on your site.') }}
            </p>
        @endunless
    </section>

    <div class="px-4 pb-10 sm:px-6 lg:px-10">
        @if ($tab === 'schedule')
            <div class="mb-4 flex flex-wrap items-center gap-2">
                <button type="button" wire:click="showWeek(-1)" class="{{ $small }}">← {{ __('studio.Previous week') }}</button>
                <button type="button" wire:click="showWeek(0)" class="{{ $small }}">{{ __('studio.This week') }}</button>
                <button type="button" wire:click="showWeek(1)" class="{{ $small }}">{{ __('studio.Next week') }} →</button>
                <span class="text-sm text-krikkit-muted">{{ $week->format('j M') }} – {{ $week->addDays(6)->format('j M Y') }}</span>
            </div>
            <div class="flex flex-col gap-3">
                @foreach ($days as $day)
                    <section wire:key="booking-day-{{ $day['date']->format('Y-m-d') }}" @class([
                        'rounded-xl border p-4',
                        'border-krikkit-fg/30 bg-krikkit-surface' => $day['date']->format('Y-m-d') === $today,
                        'border-krikkit-line' => $day['date']->format('Y-m-d') !== $today,
                    ])>
                        <h2 class="text-sm font-medium text-krikkit-fg">{{ $weekdays[$day['date']->isoWeekday()] }} {{ $day['date']->format('j M') }}</h2>
                        @if ($day['bookings']->isEmpty())
                            <p class="mt-1 text-[13px] text-krikkit-muted">{{ __('studio.No bookings') }}</p>
                        @else
                            <ul class="mt-2 flex flex-col divide-y divide-krikkit-line">
                                @foreach ($day['bookings'] as [$booking, $localStart])
                                    <li wire:key="booking-{{ $booking->id }}" class="flex flex-wrap items-start justify-between gap-2 py-2">
                                        <div class="min-w-0">
                                            <p @class(['text-sm text-krikkit-fg', 'line-through opacity-60' => $booking->status === 'cancelled'])>
                                                <strong>{{ $localStart->format('H:i') }}</strong> {{ $booking->service_name }}@if ($booking->staff_name) ({{ $booking->staff_name }})@endif · {{ $booking->customer_name }}
                                                <span class="ml-1 rounded-full bg-krikkit-soft px-2 py-0.5 text-[11px] text-krikkit-fg">{{ $statusLabel[$booking->status] ?? $booking->status }}</span>
                                                @if ($booking->deposit_satang)
                                                    @php $depositState = ['due' => __('studio.deposit due'), 'paid' => __('studio.deposit paid'), 'failed' => __('studio.deposit failed'), 'expired' => __('studio.deposit not paid in time'), 'late' => __('studio.deposit paid too late: refund it in Stripe'), 'mismatch' => __('studio.deposit amount did not match: check Stripe')][$booking->deposit_status] ?? $booking->deposit_status; @endphp
                                                    <span @class(['ml-1 rounded-full px-2 py-0.5 text-[11px]', 'bg-amber-100 text-amber-900 dark:bg-amber-950/50 dark:text-amber-100' => in_array($booking->deposit_status, ['late', 'mismatch'], true), 'bg-krikkit-soft text-krikkit-fg' => ! in_array($booking->deposit_status, ['late', 'mismatch'], true)])>฿{{ number_format($booking->deposit_satang / 100) }} {{ $depositState }}</span>
                                                @endif
                                            </p>
                                            <p class="text-[12px] text-krikkit-muted">
                                                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $booking->phone) }}" class="underline">{{ $booking->phone }}</a>
                                                @if ($booking->email) · {{ $booking->email }} @endif
                                            </p>
                                            @if ($booking->note)
                                                <p class="mt-1 whitespace-pre-line break-words text-[13px] text-krikkit-fg-soft">{{ $booking->note }}</p>
                                            @endif
                                        </div>
                                        @if ($booking->status !== 'cancelled')
                                            <div class="flex flex-wrap gap-1">
                                                @if ($booking->status === 'pending')
                                                    <button type="button" wire:click="setStatus({{ $booking->id }}, 'confirmed')" class="{{ $small }}">{{ __('studio.Confirm') }}</button>
                                                @endif
                                                @if ($booking->status !== 'attended')
                                                    <button type="button" wire:click="setStatus({{ $booking->id }}, 'attended')" class="{{ $small }}">{{ __('studio.Came') }}</button>
                                                @endif
                                                @if ($booking->status !== 'no_show')
                                                    <button type="button" wire:click="setStatus({{ $booking->id }}, 'no_show')" class="{{ $small }}">{{ __('studio.Did not come') }}</button>
                                                @endif
                                                @if (in_array($booking->status, ['pending', 'confirmed'], true) && $booking->starts_at->isFuture())
                                                    <button type="button" wire:click="startMove({{ $booking->id }})" class="{{ $small }}">{{ __('studio.Move') }}</button>
                                                @endif
                                                <button type="button" wire:click="setStatus({{ $booking->id }}, 'cancelled')" wire:confirm="{{ $booking->email ? __('studio.Cancel this booking? The time becomes free again, and the customer gets an email.') : __('studio.Cancel this booking? The time becomes free again.') }}" class="cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/40">{{ __('studio.Cancel booking') }}</button>
                                            </div>
                                        @endif
                                        @if ($movingId === $booking->id)
                                            <div class="w-full rounded-lg border border-krikkit-line bg-krikkit-soft/40 p-3" wire:key="move-{{ $booking->id }}">
                                                <p class="text-[13px] font-medium text-krikkit-fg">{{ __('studio.Move this booking to') }}</p>
                                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                                    <input type="date" wire:model.live="moveDate" class="h-9 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-sm text-krikkit-fg" aria-label="{{ __('studio.Date') }}">
                                                    <button type="button" wire:click="cancelMove" class="{{ $small }}">{{ __('studio.Cancel') }}</button>
                                                </div>
                                                @if ($moveSlots === [])
                                                    <p class="mt-2 text-[13px] text-krikkit-muted">{{ __('studio.No free times on this day. Try another day.') }}</p>
                                                @else
                                                    <div class="mt-2 flex flex-wrap gap-1">
                                                        @foreach ($moveSlots as $slot)
                                                            <button type="button" wire:click="moveTo('{{ $slot['start'] }}')" wire:key="slot-{{ $slot['start'] }}" class="{{ $small }}">{{ $slot['time'] }}</button>
                                                        @endforeach
                                                    </div>
                                                @endif
                                                @error('move') <p class="mt-2 text-[13px] text-red-700 dark:text-red-300" role="alert">{{ $message }}</p> @enderror
                                                @if ($booking->email)
                                                    <p class="mt-2 text-[12px] text-krikkit-muted">{{ __('studio.The customer gets an email with the new time.') }}</p>
                                                @endif
                                            </div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endforeach
            </div>
        @else
            <div class="grid gap-6 lg:grid-cols-2">
                <section class="rounded-xl border border-krikkit-line p-4">
                    <h2 class="text-base font-semibold text-krikkit-fg">{{ __('studio.Services') }}</h2>
                    @if ($services->isNotEmpty())
                        <ul class="mt-3 flex flex-col divide-y divide-krikkit-line">
                            @foreach ($services as $service)
                                <li wire:key="booking-service-{{ $service->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <div class="min-w-0">
                                        <p @class(['text-sm text-krikkit-fg', 'opacity-60' => ! $service->active])>
                                            {{ $service->name }}
                                            @unless ($service->active) <span class="ml-1 text-[11px] text-krikkit-muted">({{ __('studio.Not open for booking') }})</span> @endunless
                                        </p>
                                        <p class="text-[12px] text-krikkit-muted">
                                            {{ __('studio.:minutes minutes', ['minutes' => $service->duration_min]) }}
                                            @if ($service->price_satang !== null) · ฿{{ number_format($service->price_satang / 100, $service->price_satang % 100 ? 2 : 0) }} @endif
                                            @if ($service->capacity > 1) · {{ __('studio.:count people at one time', ['count' => $service->capacity]) }} @endif
                                        </p>
                                    </div>
                                    <div class="flex gap-1">
                                        <button type="button" wire:click="editService({{ $service->id }})" class="{{ $small }}">{{ __('studio.Edit') }}</button>
                                        <button type="button" wire:click="toggleService({{ $service->id }})" class="{{ $small }}">{{ $service->active ? __('studio.Stop taking bookings') : __('studio.Take bookings') }}</button>
                                        <button type="button" wire:click="deleteService({{ $service->id }})" wire:confirm="{{ __('studio.Delete this service? Bookings already made stay on the schedule.') }}" class="cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/40">{{ __('studio.Delete') }}</button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form wire:submit="saveService" class="mt-4 grid gap-3 sm:grid-cols-2">
                        <krikkit:field :label="__('studio.Service name')" class="sm:col-span-2">
                            <krikkit:input wire:model="serviceForm.name" :invalid="$errors->has('serviceForm.name')" :placeholder="__('studio.e.g. Haircut')" />
                            @error('serviceForm.name') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Description (optional)')" class="sm:col-span-2">
                            <krikkit:input wire:model="serviceForm.description" />
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Length (minutes)')">
                            <krikkit:input type="number" min="5" max="720" wire:model="serviceForm.duration_min" :invalid="$errors->has('serviceForm.duration_min')" />
                            @error('serviceForm.duration_min') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Price (baht)')">
                            <krikkit:input type="number" min="0" step="0.01" wire:model="serviceForm.price" :invalid="$errors->has('serviceForm.price')" />
                            @error('serviceForm.price') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Deposit (baht, optional)')">
                            <krikkit:input type="number" min="10" step="0.01" wire:model="serviceForm.deposit" :invalid="$errors->has('serviceForm.deposit')" />
                            @error('serviceForm.deposit') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                            @unless ($project->shopSettingsOrDefault()->acceptsStripe())
                                <p class="mt-1 text-[12px] text-krikkit-muted">{{ __('studio.Deposits are taken through Stripe. Add your Stripe keys on the Shop page first; until then customers book without paying.') }}</p>
                            @endunless
                        </krikkit:field>
                        <krikkit:field :label="__('studio.People at one time')">
                            <krikkit:input type="number" min="1" max="50" wire:model="serviceForm.capacity" :invalid="$errors->has('serviceForm.capacity')" />
                            @error('serviceForm.capacity') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <div class="flex items-end gap-2">
                            <krikkit:button type="submit" size="sm">{{ $editingServiceId ? __('studio.Save service') : __('studio.Add service') }}</krikkit:button>
                            @if ($editingServiceId)
                                <krikkit:button type="button" size="sm" variant="ghost" wire:click="cancelEditService">{{ __('studio.Cancel') }}</krikkit:button>
                            @endif
                        </div>
                    </form>
                </section>

                <section class="rounded-xl border border-krikkit-line p-4">
                    <h2 class="text-base font-semibold text-krikkit-fg">{{ __('studio.Opening hours') }}</h2>
                    <p class="mt-1 text-[13px] text-krikkit-muted">{{ __('studio.Leave a day empty when you are closed. Add a second period for a lunch break.') }}</p>
                    <div class="mt-3 flex flex-col gap-2">
                        @foreach ($weekdays as $weekday => $dayName)
                            <div wire:key="booking-hours-{{ $weekday }}" class="flex flex-wrap items-center gap-2">
                                <span class="w-20 text-sm text-krikkit-fg">{{ $dayName }}</span>
                                @forelse ($hours[$weekday] ?? [] as $index => $period)
                                    <span class="inline-flex items-center gap-1" wire:key="booking-hours-{{ $weekday }}-{{ $index }}">
                                        <input type="time" wire:model="hours.{{ $weekday }}.{{ $index }}.opens_at" class="h-9 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-sm text-krikkit-fg" aria-label="{{ __('studio.Opens') }}">
                                        <span class="text-krikkit-muted">–</span>
                                        <input type="time" wire:model="hours.{{ $weekday }}.{{ $index }}.closes_at" class="h-9 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-sm text-krikkit-fg" aria-label="{{ __('studio.Closes') }}">
                                        <button type="button" wire:click="removePeriod({{ $weekday }}, {{ $index }})" class="{{ $small }}" aria-label="{{ __('studio.Remove') }}">✕</button>
                                    </span>
                                @empty
                                    <span class="text-[13px] text-krikkit-muted">{{ __('studio.Closed') }}</span>
                                @endforelse
                                @if (count($hours[$weekday] ?? []) < 4)
                                    <button type="button" wire:click="addPeriod({{ $weekday }})" class="{{ $small }}">+ {{ __('studio.Add hours') }}</button>
                                @endif
                            </div>
                            @foreach ($errors->get('hours.'.$weekday.'.*') as $messages)
                                <krikkit:field.error>{{ $messages[0] }}</krikkit:field.error>
                            @endforeach
                        @endforeach
                    </div>
                    <div class="mt-3 flex items-center gap-3">
                        <krikkit:button size="sm" wire:click="saveHours">{{ __('studio.Save hours') }}</krikkit:button>
                        <span x-data="{ shown: false }" x-on:booking-hours-saved.window="shown = true; setTimeout(() => shown = false, 2500)" x-show="shown" x-cloak class="text-[13px] text-krikkit-muted">{{ __('studio.Saved') }}</span>
                    </div>

                    <h3 class="mt-6 text-sm font-semibold text-krikkit-fg">{{ __('studio.Closed days') }}</h3>
                    @if ($closures->isNotEmpty())
                        <ul class="mt-2 flex flex-col gap-1">
                            @foreach ($closures as $closure)
                                <li wire:key="booking-closure-{{ $closure->id }}" class="flex items-center justify-between gap-2 text-sm text-krikkit-fg">
                                    <span>{{ $closure->date->format('j M Y') }} @if ($closure->note) · <span class="text-krikkit-muted">{{ $closure->note }}</span> @endif</span>
                                    <button type="button" wire:click="removeClosure({{ $closure->id }})" class="{{ $small }}">{{ __('studio.Remove') }}</button>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form wire:submit="addClosure" class="mt-2 flex flex-wrap items-end gap-2">
                        <input type="date" wire:model="closureForm.date" class="h-9 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-sm text-krikkit-fg" aria-label="{{ __('studio.Date') }}">
                        <input type="text" wire:model="closureForm.note" maxlength="160" placeholder="{{ __('studio.Reason (optional)') }}" class="h-9 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-sm text-krikkit-fg">
                        <krikkit:button type="submit" size="sm" variant="outline">{{ __('studio.Close this day') }}</krikkit:button>
                    </form>
                    @error('closureForm.date') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                </section>

                <section class="rounded-xl border border-krikkit-line p-4 lg:col-span-2">
                    <h2 class="text-base font-semibold text-krikkit-fg">{{ __('studio.Staff') }}</h2>
                    <p class="mt-1 text-[13px] text-krikkit-muted">{{ __('studio.Add the dentists, stylists or therapists customers can choose. Each keeps their own calendar. Leave this empty if everyone shares one calendar.') }}</p>
                    @if ($staff->isNotEmpty())
                        <ul class="mt-3 flex flex-col divide-y divide-krikkit-line">
                            @foreach ($staff as $person)
                                <li wire:key="booking-staff-{{ $person->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                    <div class="min-w-0">
                                        <p @class(['text-sm text-krikkit-fg', 'opacity-60' => ! $person->active])>
                                            <strong>{{ $person->name }}</strong>
                                            @unless ($person->active) <span class="ml-1 text-[12px] text-krikkit-muted">{{ __('studio.Not taking bookings') }}</span> @endunless
                                        </p>
                                        <p class="text-[12px] text-krikkit-muted">
                                            {{ $person->services->isEmpty() ? __('studio.Every service') : $person->services->pluck('name')->join(', ') }}
                                            · {{ $person->hours_count > 0 ? __('studio.Own hours') : __('studio.Site hours') }}
                                        </p>
                                    </div>
                                    <div class="flex flex-wrap gap-1">
                                        <button type="button" wire:click="editStaff({{ $person->id }})" class="{{ $small }}">{{ __('studio.Edit') }}</button>
                                        <button type="button" wire:click="toggleStaff({{ $person->id }})" class="{{ $small }}">{{ $person->active ? __('studio.Stop taking bookings') : __('studio.Take bookings') }}</button>
                                        <button type="button" wire:click="deleteStaff({{ $person->id }})" wire:confirm="{{ __('studio.Remove this person? Their bookings stay on the schedule.') }}" class="cursor-pointer rounded-lg px-2.5 py-1.5 text-[13px] text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/40">{{ __('studio.Delete') }}</button>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <form wire:submit="saveStaff" class="mt-3 flex flex-col gap-3 rounded-lg bg-krikkit-soft/40 p-3">
                        <krikkit:field :label="__('studio.Name')">
                            <krikkit:input wire:model="staffForm.name" maxlength="80" :invalid="$errors->has('staffForm.name')" />
                            @error('staffForm.name') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        @if ($services->isNotEmpty())
                            <fieldset>
                                <legend class="text-[13px] font-medium text-krikkit-fg">{{ __('studio.Services they offer (none ticked means all)') }}</legend>
                                <div class="mt-1 flex flex-wrap gap-3">
                                    @foreach ($services as $service)
                                        <label class="inline-flex items-center gap-1.5 text-sm text-krikkit-fg" wire:key="staff-service-{{ $service->id }}">
                                            <input type="checkbox" value="{{ $service->id }}" wire:model="staffForm.services"> {{ $service->name }}
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endif
                        <label class="inline-flex items-center gap-2 text-sm text-krikkit-fg">
                            <input type="checkbox" wire:model.live="staffForm.own_hours"> {{ __('studio.Works different hours from the site') }}
                        </label>
                        @if ($staffForm['own_hours'] ?? false)
                            <div class="flex flex-col gap-2">
                                @foreach ($weekdays as $weekday => $dayName)
                                    <div wire:key="staff-hours-{{ $weekday }}" class="flex flex-wrap items-center gap-2">
                                        <span class="w-20 text-sm text-krikkit-fg">{{ $dayName }}</span>
                                        @forelse ($staffHours[$weekday] ?? [] as $index => $period)
                                            <span class="inline-flex items-center gap-1" wire:key="staff-hours-{{ $weekday }}-{{ $index }}">
                                                <input type="time" wire:model="staffHours.{{ $weekday }}.{{ $index }}.opens_at" class="h-9 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-sm text-krikkit-fg" aria-label="{{ __('studio.Opens') }}">
                                                <span class="text-krikkit-muted">–</span>
                                                <input type="time" wire:model="staffHours.{{ $weekday }}.{{ $index }}.closes_at" class="h-9 rounded-lg border border-krikkit-line bg-krikkit-surface px-2 text-sm text-krikkit-fg" aria-label="{{ __('studio.Closes') }}">
                                                <button type="button" wire:click="removeStaffPeriod({{ $weekday }}, {{ $index }})" class="{{ $small }}" aria-label="{{ __('studio.Remove') }}">✕</button>
                                            </span>
                                        @empty
                                            <span class="text-[13px] text-krikkit-muted">{{ __('studio.Off') }}</span>
                                        @endforelse
                                        @if (count($staffHours[$weekday] ?? []) < 4)
                                            <button type="button" wire:click="addStaffPeriod({{ $weekday }})" class="{{ $small }}">+ {{ __('studio.Add hours') }}</button>
                                        @endif
                                    </div>
                                    @foreach ($errors->get('staffHours.'.$weekday.'.*') as $messages)
                                        <krikkit:field.error>{{ $messages[0] }}</krikkit:field.error>
                                    @endforeach
                                @endforeach
                            </div>
                        @endif
                        <div class="flex items-end gap-2">
                            <krikkit:button type="submit" size="sm">{{ $editingStaffId ? __('studio.Save person') : __('studio.Add person') }}</krikkit:button>
                            @if ($editingStaffId)
                                <krikkit:button type="button" size="sm" variant="ghost" wire:click="cancelEditStaff">{{ __('studio.Cancel') }}</krikkit:button>
                            @endif
                        </div>
                    </form>
                </section>

                <section class="rounded-xl border border-krikkit-line p-4 lg:col-span-2">
                    <h2 class="text-base font-semibold text-krikkit-fg">{{ __('studio.Booking rules') }}</h2>
                    <form wire:submit="saveSettings" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <krikkit:field :label="__('studio.Times start every')">
                            <select wire:model="settingsForm.slot_interval_min" class="{{ $selectClass }}">
                                @foreach ($intervals as $minutes)
                                    <option value="{{ $minutes }}">{{ __('studio.:minutes minutes', ['minutes' => $minutes]) }}</option>
                                @endforeach
                            </select>
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Book at least (minutes ahead)')">
                            <krikkit:input type="number" min="0" max="20160" wire:model="settingsForm.min_notice_min" :invalid="$errors->has('settingsForm.min_notice_min')" />
                            @error('settingsForm.min_notice_min') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Book up to (days ahead)')">
                            <krikkit:input type="number" min="1" max="365" wire:model="settingsForm.max_days_ahead" :invalid="$errors->has('settingsForm.max_days_ahead')" />
                            @error('settingsForm.max_days_ahead') <krikkit:field.error>{{ $message }}</krikkit:field.error> @enderror
                        </krikkit:field>
                        <krikkit:field :label="__('studio.Time zone')">
                            <select wire:model="settingsForm.timezone" class="{{ $selectClass }}">
                                @foreach ($timezones as $zone)
                                    <option value="{{ $zone }}">{{ $zone }}</option>
                                @endforeach
                            </select>
                        </krikkit:field>
                        <div class="sm:col-span-2">
                            <krikkit:switch wire:model="settingsForm.shared_schedule" :label="__('studio.One schedule for all services (a booking for any service blocks that time)')" />
                        </div>
                        <div class="sm:col-span-2">
                            <krikkit:switch wire:model="settingsForm.auto_confirm" :label="__('studio.Confirm bookings straight away')" />
                        </div>
                        <div class="sm:col-span-2">
                            <krikkit:switch wire:model="settingsForm.send_reminders" :label="__('studio.Email customers a reminder the day before')" />
                        </div>
                        <div class="flex items-center gap-3 sm:col-span-2 lg:col-span-4">
                            <krikkit:button type="submit" size="sm">{{ __('studio.Save rules') }}</krikkit:button>
                            <span x-data="{ shown: false }" x-on:booking-settings-saved.window="shown = true; setTimeout(() => shown = false, 2500)" x-show="shown" x-cloak class="text-[13px] text-krikkit-muted">{{ __('studio.Saved') }}</span>
                        </div>
                    </form>
                </section>
            </div>
        @endif
    </div>
</x-studio.frame>
