@php
    $branch = $catalog->branch();
    $address = $website->setting('address', $site) ?? trim(implode(', ', array_filter([$branch?->address_line1, $branch?->city])));
    $phone = $website->setting('phone', $site) ?? $branch?->phone;
    $email = $website->setting('email', $site) ?? $branch?->email;
    $note = \App\Support\Website\Website::priceNote();
@endphp
<footer class="hx-footer">
    <div class="hx-container hx-footer-grid">
        <div class="grid content-start gap-4">
            @include('website.partials.logo')
            <p>{{ $website->setting('footer_about', $site) ?? ($site->tagline ?: __('Family recipes, fresh spices and a warm welcome.')) }}</p>
            @include('website.partials.socials')
        </div>
        <div>
            <h2 class="hx-footer-title">{{ __('Useful Links') }}</h2>
            <ul class="hx-footer-links">
                <li><a href="{{ route('tenant.site.menu') }}">{{ __('Menu') }}</a></li>
                <li><a href="{{ route('tenant.site.about') }}">{{ __('About us') }}</a></li>
                @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<li><a href="{{ route('tenant.site.reservations') }}">{{ __('Reservations') }}</a></li>@endif
                <li><a href="{{ route('tenant.site.blog') }}">{{ __('Blog') }}</a></li>
                @foreach (\App\Models\TenantPage::query()->where('is_published', true)->where('show_in_footer', true)->orderBy('sort')->get() as $page)<li><a href="{{ route('tenant.site.page', $page->slug) }}">{{ $page->title }}</a></li>@endforeach
            </ul>
        </div>
        <div>
            <h2 class="hx-footer-title">{{ __('Contact') }}</h2>
            <ul class="grid gap-4">
                @if ($address)<li class="hx-contact"><span class="hx-contact-icon"><x-ui.icon name="map-pin" class="size-4" /></span>{{ $address }}</li>@endif
                @if ($phone)<li class="hx-contact"><span class="hx-contact-icon"><x-ui.icon name="phone" class="size-4" /></span><a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}">{{ $phone }}</a></li>@endif
                @if ($email)<li class="hx-contact"><span class="hx-contact-icon"><x-ui.icon name="mail" class="size-4" /></span><a href="mailto:{{ $email }}">{{ $email }}</a></li>@endif
            </ul>
        </div>
        <div>
            <h2 class="hx-footer-title">{{ __('Subscribe Here') }}</h2>
            <p class="mb-4">{{ __('New dishes, events and offers in your inbox. No spam.') }}</p>
            <form method="post" action="{{ route('tenant.site.newsletter') }}" class="hx-subscribe">
                <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
                <label for="hx-sub" class="sr-only">{{ __('Email') }}</label>
                <input id="hx-sub" type="email" name="email" required maxlength="160" autocomplete="email" placeholder="{{ __('Your email') }}">
                <button type="submit">{{ __('Subscribe') }}</button>
            </form>
            @if (session('subscribed'))<p class="mt-2 text-sm" role="status">{{ session('subscribed') }}</p>@endif
        </div>
    </div>
    <div class="hx-container hx-footer-bottom">
        <p>© {{ now()->year }} {{ tenant()->name }}</p>
        <p class="flex items-center gap-3" aria-label="{{ __('We accept') }}"><x-ui.icon name="credit-card" class="size-5" /><x-ui.icon name="banknote" class="size-5" /><x-ui.icon name="wallet" class="size-5" /><x-ui.icon name="smartphone" class="size-5" /></p>
        @if ($note)<p>{{ __('Prices in :currency :note', ['currency' => tenant()->currency_code, 'note' => $note]) }}</p>@endif
    </div>
</footer>
