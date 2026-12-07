@php
    $format = \App\Support\Money\MoneyFormat::for(tenant());
    $verified = $customer->email_verified_at !== null;
    $points = (int) ($customer->points_balance ?? 0);
    $orders = $verified ? \App\Models\Order::query()->withCount('items')->where('customer_id', $customer->id)->latest('placed_at')->limit(8)->get() : collect();
    $reservations = \App\Models\Reservation::query()->where('customer_id', $customer->id)->where('starts_at', '>=', now()->subDays(30))->orderBy('starts_at')->limit(10)->get();
    $gifts = \App\Models\LoyaltyGift::query()->with('reward')->where('customer_id', $customer->id)->where('status', 'available')->get();
    // Progress to the next reward the guest cannot afford yet (cheapest first).
    $next = \App\Models\LoyaltyReward::query()->where('is_active', true)->where('points_cost', '>', $points)->orderBy('points_cost')->first();
    $progress = $next ? (int) min(100, round($points * 100 / max(1, $next->points_cost))) : 100;
    $addresses = \App\Models\CustomerAddress::query()->where('customer_id', $customer->id)->orderByDesc('is_default')->orderBy('id')->get();
    $open = fn ($r) => in_array($r->status, [\App\Enums\ReservationStatus::Pending, \App\Enums\ReservationStatus::Confirmed], true) && $r->starts_at->isFuture();
    $tz = \App\Support\Branches\LocalTime::zone();
@endphp
<x-layouts.site :title="__('My account')">
    <div class="ac">
        <header class="ac-head">
            <div class="min-w-0">
                <h1 class="co-title">{{ __('Hello, :name', ['name' => $customer->name]) }}</h1>
                <p class="mt-1 break-all text-ink-soft">{{ $customer->email }}</p>
            </div>
            <form method="POST" action="{{ route('tenant.logout') }}">@csrf<button type="submit" class="btn btn-quiet min-h-11">{{ __('Sign out') }}</button></form>
        </header>

        @unless ($verified)
            <div class="co-nudge"><x-ui.icon name="mail" class="size-4" />{{ __('Confirm your email to see your orders here.') }}
                <form method="POST" action="{{ route('tenant.verification.send') }}">@csrf<button type="submit" class="underline font-bold">{{ __('Send the link again') }}</button></form></div>
        @endunless

        <div class="ac-grid">
            <section class="co-card" aria-labelledby="points-title">
                <h2 id="points-title" class="co-h"><x-ui.icon name="star" class="size-5" />{{ __('Loyalty points') }}</h2>
                <p class="ac-big">{{ number_format($points) }}</p>
                @if ($next)
                    <div class="ac-bar" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $next->points_cost }}" aria-valuenow="{{ $points }}" aria-label="{{ __('Points towards :reward', ['reward' => $next->name]) }}"><span style="inline-size: {{ $progress }}%"></span></div>
                    <p class="co-hint">{{ __(':n more points for :reward', ['n' => number_format($next->points_cost - $points), 'reward' => $next->name]) }}</p>
                @else
                    <p class="co-hint">{{ __('Earn points with every order.') }}</p>
                @endif
            </section>
            <section class="co-card" aria-labelledby="gifts-title">
                <h2 id="gifts-title" class="co-h"><x-ui.icon name="gift" class="size-5" />{{ __('Your gifts') }}</h2>
                <ul class="co-lines">
                    @forelse ($gifts as $gift)
                        <li class="co-line"><span class="co-line-name">{{ $gift->reward?->name }}</span>@if ($gift->code)<code class="font-mono">{{ $gift->code }}</code>@endif</li>
                    @empty
                        <li class="co-hint">{{ __('No gifts yet. Rewards appear here when you have enough points.') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <section class="co-card" aria-labelledby="orders-title">
            <h2 id="orders-title" class="co-h"><x-ui.icon name="shopping-bag" class="size-5" />{{ __('Recent orders') }}</h2>
            <ul class="co-lines">
                @forelse ($orders as $order)
                    <li class="co-line ac-row">
                        <div class="min-w-0">
                            <p class="co-line-name">{{ __('Order #:n', ['n' => $order->daily_number]) }} · {{ \App\Support\Branches\LocalTime::of($order->placed_at)?->isoFormat('LL') }}</p>
                            <p class="co-line-sub">{{ trans_choice(':n item|:n items', $order->items_count, ['n' => $order->items_count]) }} · {{ $format->format($order->total_minor) }} · {{ __(ucfirst(str_replace('_', ' ', $order->status->value))) }}</p>
                        </div>
                        <div class="ac-actions">
                            <a href="{{ route('tenant.site.order', $order->reference) }}" class="btn btn-quiet min-h-11">{{ __('View') }}</a>
                            <form method="POST" action="{{ route('tenant.account.reorder', $order->reference) }}">@csrf<button type="submit" class="co-place ac-btn">{{ __('Reorder') }}</button></form>
                        </div>
                    </li>
                @empty
                    <li class="co-hint">{{ __('No orders yet.') }} <a href="{{ route('tenant.site.menu') }}" class="underline">{{ __('See the menu') }}</a></li>
                @endforelse
            </ul>
        </section>

        <section class="co-card" aria-labelledby="reservations-title">
            <h2 id="reservations-title" class="co-h"><x-ui.icon name="calendar" class="size-5" />{{ __('Reservations') }}</h2>
            <ul class="co-lines">
                @forelse ($reservations as $reservation)
                    @php $local = $reservation->starts_at->setTimezone($tz) @endphp
                    <li class="co-line ac-row" x-data="{ edit: false }">
                        <div class="min-w-0">
                            <p class="co-line-name">{{ $local->isoFormat('LLL') }}</p>
                            <p class="co-line-sub">{{ trans_choice(':n guest|:n guests', $reservation->party_size, ['n' => $reservation->party_size]) }} · {{ __(ucfirst(str_replace('_', ' ', $reservation->status->value))) }}</p>
                            @if ($open($reservation))
                                <form method="POST" action="{{ route('tenant.account.reservations.change', $reservation->id) }}" class="ac-change" x-show="edit" x-cloak>@csrf
                                    <label><span>{{ __('Date') }}</span><input type="date" name="date" class="input" value="{{ $local->format('Y-m-d') }}" min="{{ now($tz)->format('Y-m-d') }}" required></label>
                                    <label><span>{{ __('Time') }}</span><input type="time" name="time" class="input" value="{{ $local->format('H:i') }}" step="900" required></label>
                                    <label><span>{{ __('Guests') }}</span><input type="number" name="party_size" class="input" value="{{ $reservation->party_size }}" min="1" max="50" required></label>
                                    <button type="submit" class="co-place ac-btn">{{ __('Save change') }}</button>
                                </form>
                            @endif
                        </div>
                        @if ($open($reservation))
                            <div class="ac-actions">
                                <button type="button" class="btn btn-quiet min-h-11" x-on:click="edit = !edit" x-text="edit ? @js(__('Close')) : @js(__('Change'))">{{ __('Change') }}</button>
                                <form method="POST" action="{{ route('tenant.account.reservations.cancel', $reservation->id) }}" x-on:submit="if (!confirm(@js(__('Cancel this booking?')))) $event.preventDefault()">@csrf<button type="submit" class="btn btn-quiet min-h-11">{{ __('Cancel') }}</button></form>
                            </div>
                        @endif
                    </li>
                @empty
                    <li class="co-hint">{{ __('No reservations.') }} <a href="{{ route('tenant.site.reservations') }}" class="underline">{{ __('Book a table') }}</a></li>
                @endforelse
            </ul>
            @error('date')<p class="co-error">{{ $message }}</p>@enderror @error('time')<p class="co-error">{{ $message }}</p>@enderror @error('party_size')<p class="co-error">{{ $message }}</p>@enderror
        </section>

        <div class="ac-grid">
            <section class="co-card" aria-labelledby="profile-title">
                <h2 id="profile-title" class="co-h"><x-ui.icon name="user" class="size-5" />{{ __('Profile') }}</h2>
                <form method="POST" action="{{ route('tenant.account.profile') }}" class="co-fields">@csrf
                    <label class="co-field co-wide"><span class="co-label">{{ __('Name') }}</span><input type="text" name="name" class="input" value="{{ old('name', $customer->name) }}" maxlength="80" autocomplete="name" required></label>
                    <label class="co-field co-wide"><span class="co-label">{{ __('Phone') }}</span><input type="tel" name="phone" inputmode="tel" class="input" value="{{ old('phone', $customer->phone) }}" maxlength="32" autocomplete="tel"></label>
                    @error('name')<p class="co-error co-wide">{{ $message }}</p>@enderror @error('phone')<p class="co-error co-wide">{{ $message }}</p>@enderror
                    <button type="submit" class="co-place ac-btn co-wide">{{ __('Save profile') }}</button>
                </form>
            </section>

            <section class="co-card" aria-labelledby="addresses-title" x-data="{ add: false }">
                <h2 id="addresses-title" class="co-h"><x-ui.icon name="map-pin" class="size-5" />{{ __('Saved addresses') }}</h2>
                <ul class="co-lines">
                    @forelse ($addresses as $address)
                        <li class="co-line ac-row">
                            <div class="min-w-0"><p class="co-line-name">{{ $address->label ?: __('Address') }}@if ($address->is_default) <small class="co-hint">· {{ __('Default') }}</small>@endif</p>
                                <p class="co-line-sub">{{ collect([$address->line1, $address->line2, $address->city, $address->postal_code])->filter()->implode(', ') }}</p></div>
                            <form method="POST" action="{{ route('tenant.account.addresses.delete', $address->id) }}">@csrf<button type="submit" class="cd-remove" aria-label="{{ __('Remove address') }}"><x-ui.icon name="trash-2" class="size-4" /></button></form>
                        </li>
                    @empty
                        <li class="co-hint">{{ __('No saved addresses yet.') }}</li>
                    @endforelse
                </ul>
                <button type="button" class="btn btn-quiet min-h-11" x-on:click="add = !add" x-show="!add">{{ __('Add an address') }}</button>
                <form method="POST" action="{{ route('tenant.account.addresses.store') }}" class="co-fields" x-show="add" x-cloak>@csrf
                    <label class="co-field"><span class="co-label">{{ __('Label') }}</span><input type="text" name="label" class="input" maxlength="40" placeholder="{{ __('Home, Work…') }}"></label>
                    <label class="co-field"><span class="co-label">{{ __('Postcode') }}</span><input type="text" name="postal_code" inputmode="numeric" class="input" maxlength="12" autocomplete="postal-code"></label>
                    <label class="co-field co-wide"><span class="co-label">{{ __('Street address') }}</span><input type="text" name="line1" class="input" maxlength="120" autocomplete="address-line1" required></label>
                    <label class="co-field co-wide"><span class="co-label">{{ __('Unit, floor (optional)') }}</span><input type="text" name="line2" class="input" maxlength="120" autocomplete="address-line2"></label>
                    <label class="co-field"><span class="co-label">{{ __('Suburb or city') }}</span><input type="text" name="city" class="input" maxlength="80" autocomplete="address-level2" required></label>
                    <label class="co-field"><span class="co-label">{{ __('State') }}</span><input type="text" name="region" class="input" maxlength="40" autocomplete="address-level1"></label>
                    <label class="co-field co-wide flex-row items-center gap-2"><input type="checkbox" name="is_default" value="1"> {{ __('Use as my default address') }}</label>
                    @error('line1')<p class="co-error co-wide">{{ $message }}</p>@enderror @error('city')<p class="co-error co-wide">{{ $message }}</p>@enderror
                    <button type="submit" class="co-place ac-btn co-wide">{{ __('Save address') }}</button>
                </form>
            </section>
        </div>
    </div>
</x-layouts.site>
