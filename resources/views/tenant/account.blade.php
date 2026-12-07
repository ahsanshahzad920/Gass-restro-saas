@php
    $format = \App\Support\Money\MoneyFormat::for(tenant());
    $verified = $customer->email_verified_at !== null;
    $orders = $verified ? \App\Models\Order::query()->where('customer_id', $customer->id)->latest('placed_at')->limit(10)->get() : collect();
    $reservations = \App\Models\Reservation::query()->where('customer_id', $customer->id)->where('starts_at', '>=', now()->subDays(30))->orderBy('starts_at')->limit(10)->get();
    $gifts = \App\Models\LoyaltyGift::query()->with('reward')->where('customer_id', $customer->id)->where('status', 'available')->get();
@endphp
<x-layouts.site :title="__('My account')">
    <div class="grid gap-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-extrabold">{{ __('Hello, :name', ['name' => $customer->name]) }}</h1>
                <p class="mt-1 break-all text-ink-soft">{{ $customer->email }}</p>
            </div>
            <form method="POST" action="{{ route('tenant.logout') }}">@csrf<button type="submit" class="btn btn-quiet">{{ __('Sign out') }}</button></form>
        </div>

        @unless ($verified)
            <div class="panel p-6"><p>{{ __('Confirm your email to see earlier orders here.') }}</p>
                <form method="POST" action="{{ route('tenant.verification.send') }}" class="mt-3">@csrf<button type="submit" class="btn btn-quiet">{{ __('Send the link again') }}</button></form></div>
        @endunless

        <div class="grid gap-4 sm:grid-cols-2">
            <section class="panel p-6" aria-labelledby="points-title">
                <h2 id="points-title" class="text-lg font-bold">{{ __('Loyalty points') }}</h2>
                <p class="mt-2 text-4xl font-extrabold tabular-nums">{{ number_format((int) ($customer->points_balance ?? 0)) }}</p>
            </section>
            <section class="panel p-6" aria-labelledby="gifts-title">
                <h2 id="gifts-title" class="text-lg font-bold">{{ __('Your gifts') }}</h2>
                <ul class="mt-2 grid gap-2">
                    @forelse ($gifts as $gift)
                        <li class="flex justify-between gap-3"><span>{{ $gift->reward?->name }}</span>@if ($gift->code)<code class="font-mono">{{ $gift->code }}</code>@endif</li>
                    @empty
                        <li class="text-ink-soft">{{ __('No gifts yet.') }}</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <section class="panel p-6" aria-labelledby="orders-title">
            <h2 id="orders-title" class="text-lg font-bold">{{ __('Recent orders') }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @forelse ($orders as $order)
                    <li class="flex flex-wrap justify-between gap-3 py-2"><span>{{ $order->reference }} · {{ \App\Support\Branches\LocalTime::of($order->placed_at)?->isoFormat('LL') }}</span><span class="tabular-nums">{{ $format->format($order->total_minor) }} · {{ __(ucfirst(str_replace('_', ' ', $order->status->value))) }}</span></li>
                @empty
                    <li class="py-2 text-ink-soft">{{ __('No orders yet.') }}</li>
                @endforelse
            </ul>
        </section>

        <section class="panel p-6" aria-labelledby="reservations-title">
            <h2 id="reservations-title" class="text-lg font-bold">{{ __('Reservations') }}</h2>
            <ul class="mt-3 divide-y divide-line">
                @forelse ($reservations as $reservation)
                    <li class="flex flex-wrap justify-between gap-3 py-2"><span>{{ \App\Support\Branches\LocalTime::of($reservation->starts_at)?->isoFormat('LLL') }}</span><span>{{ trans_choice(':n guest|:n guests', $reservation->party_size, ['n' => $reservation->party_size]) }} · {{ __(ucfirst(str_replace('_', ' ', $reservation->status->value))) }}</span></li>
                @empty
                    <li class="py-2 text-ink-soft">{{ __('No reservations.') }}</li>
                @endforelse
            </ul>
        </section>
    </div>
</x-layouts.site>
