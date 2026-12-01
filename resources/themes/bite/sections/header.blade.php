{{-- Bite header: logo, uppercase nav, today's opening time, "Reservation" and — only when the guest
     came from a table QR code (?table=) — a "Call waiter" button that alerts the staff for that table. --}}
@php
    $cartCount = (int) session('site.cart_count', 0);
    $branch = $catalog->branch();
    $today = $branch ? \App\Models\OpeningHour::query()->where('branch_id', $branch->id)
        ->where('weekday', now(\App\Support\Branches\BusinessDay::timezone($branch))->isoWeekday())->orderBy('opens_at')->get() : collect();
    $tableToken = is_string(request()->query('table')) ? request()->query('table') : null;
    $table = $tableToken ? \App\Models\DiningTable::query()->where('qr_token', $tableToken)->first() : null;
@endphp
<header x-data="{ open: false }" class="ws-header sticky top-0 z-30">
    <div class="ws-container flex min-h-20 items-center justify-between gap-4 py-3">
        @include('website.partials.logo')
        <nav class="hidden items-center gap-6 text-sm font-bold uppercase tracking-wider xl:flex" aria-label="{{ __('Main') }}">
            @include('website.partials.nav', ['class' => 'ws-navlink'])
        </nav>
        <div class="flex items-center gap-3">
            <p class="hidden items-center gap-2 text-sm lg:flex">
                <x-ui.icon name="clock" class="size-5 text-[var(--ws-primary)]" />
                <span><span class="block text-xs uppercase opacity-70">{{ __('Opening time today') }}</span>
                    <strong class="tabular-nums">{{ $today->isEmpty() ? __('Closed') : $today->map(fn ($h) => substr($h->opens_at, 0, 5).'–'.substr($h->closes_at, 0, 5))->implode(', ') }}</strong></span>
            </p>
            @if ($table)
                <form method="post" action="{{ route('tenant.site.call-waiter') }}">
                    <input type="hidden" name="table" value="{{ $table->qr_token }}">
                    <button type="submit" class="ws-btn ws-btn-outline min-h-11"><x-ui.icon name="hand" class="size-4" />{{ __('Call waiter') }}</button>
                </form>
            @endif
            @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))
                <a href="{{ route('tenant.site.reservations') }}" class="ws-btn ws-btn-solid hidden sm:inline-flex">{{ __('Reservation') }}</a>
            @endif
            <button type="button" class="grid size-11 place-items-center xl:hidden" @click="open = !open" :aria-expanded="open" aria-controls="ws-mobile-nav" aria-label="{{ __('Menu') }}"><x-ui.icon name="menu" class="size-6" /></button>
        </div>
    </div>
    <nav id="ws-mobile-nav" x-show="open" x-cloak x-transition @keydown.escape.window="open = false" class="border-t border-white/15 xl:hidden" aria-label="{{ __('Main') }}">
        <div class="ws-container grid gap-1 py-3 font-bold uppercase">@include('website.partials.nav', ['class' => 'px-3 py-3 hover:bg-white/10'])</div>
    </nav>
</header>
