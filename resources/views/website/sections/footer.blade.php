@php
    $branch = $catalog->branch();
    $hours = $branch ? \App\Models\OpeningHour::query()->where('branch_id', $branch->id)->orderBy('weekday')->orderBy('opens_at')->get()->groupBy('weekday') : collect();
    $days = [1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday')];
    $footerPages = \App\Models\TenantPage::query()->where('is_published', true)->where('show_in_footer', true)->orderBy('sort')->get();
@endphp
<footer class="ws-footer">
    <div class="ws-container grid gap-10 py-14 sm:grid-cols-2 lg:grid-cols-4">
        <div class="grid content-start gap-4">
            @include('website.partials.logo')
            @if ($site->tagline)<p class="opacity-80">{{ $site->tagline }}</p>@endif
            @include('website.partials.socials')
        </div>
        <div>
            <h2 class="ws-h text-lg font-bold">{{ __('Opening hours') }}</h2>
            <dl class="mt-4 grid gap-1 text-sm">
                @forelse ($hours as $day => $slots)
                    <div class="flex justify-between gap-3"><dt>{{ $days[$day] ?? $day }}</dt><dd class="tabular-nums">{{ $slots->map(fn ($h) => substr($h->opens_at, 0, 5).'–'.substr($h->closes_at, 0, 5))->implode(', ') }}</dd></div>
                @empty
                    <p class="opacity-75">{{ __('Call us for today’s hours.') }}</p>
                @endforelse
            </dl>
        </div>
        <div>
            <h2 class="ws-h text-lg font-bold">{{ __('Links') }}</h2>
            <ul class="mt-4 grid gap-2 text-sm">
                <li><a href="{{ route('tenant.site.menu') }}" class="hover:underline">{{ __('Menu') }}</a></li>
                <li><a href="{{ route('tenant.site.gallery') }}" class="hover:underline">{{ __('Gallery') }}</a></li>
                <li><a href="{{ route('tenant.site.team') }}" class="hover:underline">{{ __('Team') }}</a></li>
                <li><a href="{{ route('tenant.site.faq') }}" class="hover:underline">{{ __('FAQ') }}</a></li>
                @foreach ($footerPages as $page)<li><a href="{{ route('tenant.site.page', $page->slug) }}" class="hover:underline">{{ $page->title }}</a></li>@endforeach
            </ul>
        </div>
        <div class="grid content-start gap-3 text-sm">
            <h2 class="ws-h text-lg font-bold">{{ __('Contact') }}</h2>
            @if ($address = $website->setting('address', $site) ?? trim(implode(', ', array_filter([$branch?->address_line1, $branch?->city]))))<p class="flex gap-2"><x-ui.icon name="map-pin" class="size-4 shrink-0" />{{ $address }}</p>@endif
            @if ($phone = $website->setting('phone', $site) ?? $branch?->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="flex gap-2 hover:underline"><x-ui.icon name="phone" class="size-4 shrink-0" />{{ $phone }}</a>@endif
            @if ($email = $website->setting('email', $site) ?? $branch?->email)<a href="mailto:{{ $email }}" class="flex gap-2 hover:underline"><x-ui.icon name="mail" class="size-4 shrink-0" />{{ $email }}</a>@endif
            @if (($theme->variants['footer'] ?? '') === 'newsletter')
                <div class="mt-2">@include('website.partials.newsletter-form', ['id' => 'footer'])</div>
            @endif
        </div>
    </div>
    <div class="border-t border-current/15">
        <div class="ws-container flex flex-wrap items-center justify-between gap-3 py-5 text-sm opacity-80">
            <p>© {{ now()->year }} {{ tenant()->name }}</p>
            <p class="flex items-center gap-3" aria-label="{{ __('We accept') }}"><x-ui.icon name="credit-card" class="size-5" /><x-ui.icon name="banknote" class="size-5" /><x-ui.icon name="wallet" class="size-5" /><x-ui.icon name="smartphone" class="size-5" /></p>
        </div>
    </div>
</footer>
