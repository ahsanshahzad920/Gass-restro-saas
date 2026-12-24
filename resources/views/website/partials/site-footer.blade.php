{{-- The one restaurant footer for every theme: brand + tagline + socials, useful links, contact with opening
     hours, newsletter; bottom bar with copyright and "Powered by Dine In" (hidden on plans with white-label). --}}
@php
    $branch = $catalog->branch();
    $address = $website->setting('address', $site) ?? trim(implode(', ', array_filter([$branch?->address_line1, $branch?->address_line2, $branch?->city])));
    $phone = $website->setting('phone', $site) ?? $branch?->phone;
    $email = $website->setting('email', $site) ?? $branch?->email;
    $tagline = $website->setting('footer_about', $site) ?? ($site->tagline ?: __('Good food, made fresh at :name.', ['name' => tenant()->name]));
    $legal = \App\Models\TenantPage::query()->where('is_published', true)->where(fn ($q) => $q->where('show_in_footer', true)->orWhereIn('slug', ['privacy', 'terms']))->orderBy('sort')->get(['slug', 'title']);

    // Opening hours as short lines: "Mon–Fri 11:00–22:00", days with the same hours grouped.
    $week = \App\Support\Website\Hours::state($branch)['week'];
    $days = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];
    $groups = [];
    foreach ($days as $d => $name) {
        $slots = collect($week->get($d, []))->map(fn ($s) => substr($s->opens_at, 0, 5).'–'.substr($s->closes_at, 0, 5))->implode(', ') ?: __('Closed');
        $last = array_key_last($groups);
        if ($last !== null && $groups[$last]['slots'] === $slots && $groups[$last]['to'] === $d - 1) {
            $groups[$last]['to'] = $d;
        } else {
            $groups[] = ['from' => $d, 'to' => $d, 'slots' => $slots];
        }
    }
    $hasHours = $week->isNotEmpty();
    $tenant = tenant();
    $whiteLabel = $tenant instanceof \App\Models\Tenant && \App\Support\Tenancy\TenantPlan::grants(app(\App\Support\Tenancy\TenantPlan::class)->current($tenant), 'website.white_label');
    $newsletter = $website->setting('newsletter_enabled', $site) !== '0';
    // Staff (cashier, waiter, kitchen, manager, owner) sign in to the back office on the central domain.
    $staffPort = config('dinein.port');
    $staffLoginUrl = config('dinein.scheme').'://'.config('dinein.central_domain').($staffPort ? ':'.$staffPort : '').'/login';
@endphp
<footer class="sf">
    <div class="ws-container sf-grid">
        <div class="sf-col sf-brand">
            <a href="{{ route('tenant.home') }}" class="sh-brand" aria-label="{{ tenant()->name }} – {{ __('Home') }}">
                @if ($logo = $site->getFirstMediaUrl('logo'))
                    <img src="{{ $logo }}" alt="" class="sh-logo" width="44" height="44">
                @else
                    <span class="sh-mono" aria-hidden="true">{{ mb_strtoupper(mb_substr(tenant()->name, 0, 1)) }}</span>
                @endif
                <span class="sh-name">{{ tenant()->name }}</span>
            </a>
            <p class="sf-tagline">{{ $tagline }}</p>
            @include('website.partials.socials')
        </div>

        <div class="sf-col">
            <h2 class="sf-title">{{ __('Useful links') }}</h2>
            <ul class="sf-links">
                <li><a href="{{ route('tenant.site.menu') }}">{{ __('Menu') }}</a></li>
                <li><a href="{{ route('tenant.site.about') }}">{{ __('About us') }}</a></li>
                <li><a href="{{ route('tenant.site.contact') }}">{{ __('Contact') }}</a></li>
                @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<li><a href="{{ route('tenant.site.reservations') }}">{{ __('Reservations') }}</a></li>@endif
                @foreach ($legal as $p)<li><a href="{{ route('tenant.site.page', $p->slug) }}">{{ $p->title }}</a></li>@endforeach
                <li><a href="{{ $staffLoginUrl }}">{{ __('Staff login') }}</a></li>
            </ul>
        </div>

        <div class="sf-col">
            <h2 class="sf-title">{{ __('Contact us') }}</h2>
            <ul class="sf-contact">
                @if ($address)<li><x-ui.icon name="map-pin" class="size-4" /><a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($address) }}" target="_blank" rel="noopener">{{ $address }}</a></li>@endif
                @if ($phone)<li><x-ui.icon name="phone" class="size-4" /><a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" dir="ltr">{{ $phone }}</a></li>@endif
                @if ($email)<li><x-ui.icon name="mail" class="size-4" /><a href="mailto:{{ $email }}">{{ $email }}</a></li>@endif
                @if ($hasHours)
                    <li class="sf-hours"><x-ui.icon name="clock" class="size-4" /><span>
                        @foreach ($groups as $g)<span class="block">{{ $days[$g['from']] }}@if ($g['to'] !== $g['from'])–{{ $days[$g['to']] }}@endif <span dir="ltr">{{ $g['slots'] }}</span></span>@endforeach
                    </span></li>
                @endif
            </ul>
        </div>

        @if ($newsletter)
            <div class="sf-col">
                <h2 class="sf-title">{{ __('Subscribe to our newsletter') }}</h2>
                <p class="sf-muted">{{ __('New dishes, offers and events, now and then. No spam.') }}</p>
                <form method="post" action="{{ route('tenant.site.newsletter') }}" class="sf-news">
                    <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
                    <label class="sr-only" for="sf-email">{{ __('Email') }}</label>
                    <input id="sf-email" type="email" name="email" required maxlength="160" autocomplete="email" placeholder="{{ __('Enter your email') }}">
                    <button type="submit" aria-label="{{ __('Subscribe') }}"><x-ui.icon name="send" class="size-5" /></button>
                </form>
                @if (session('subscribed'))<p class="sf-note" role="status">{{ session('subscribed') }}</p>@endif
                {{-- Error pages render without the session's error bag. --}}
                @if (isset($errors) && $errors->has('email'))<p class="sf-note is-error" role="alert">{{ $errors->first('email') }}</p>@endif
            </div>
        @endif
    </div>
    <div class="sf-bottom">
        <div class="ws-container sf-bottom-row">
            <p>© {{ now()->year }} {{ tenant()->name }}. {{ __('All rights reserved.') }}</p>
            @unless ($whiteLabel)<p>{{ __('Powered by') }} <a href="{{ config('app.url') }}" rel="noopener">Dine In</a></p>@endunless
        </div>
    </div>
</footer>
