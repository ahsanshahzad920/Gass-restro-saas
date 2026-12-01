@php($hours = \App\Support\Website\Hours::state($catalog->branch()))
@php($days = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')])
<footer class="ws-footer ws-heritage-footer">
    @include('theme-heritage::partials.divider')
    <div class="ws-container grid gap-10 py-14 md:grid-cols-3">
        <div class="grid content-start gap-4">@include('website.partials.logo')@if ($site->tagline)<p class="opacity-80">{{ $site->tagline }}</p>@endif @include('website.partials.socials')</div>
        <div>
            <h2 class="ws-h text-lg font-semibold">{{ __('Hours') }}</h2>
            <dl class="mt-3 grid gap-1 text-sm">
                @foreach ($days as $n => $day)
                    <div @class(['flex justify-between gap-3', 'font-bold text-[var(--ws-gold)]' => $n === $hours['today']])><dt>{{ $day }}</dt><dd class="tabular-nums">{{ ($s = $hours['week']->get($n)) ? $s->map(fn ($h) => substr($h->opens_at, 0, 5).'–'.substr($h->closes_at, 0, 5))->implode(', ') : __('Closed') }}</dd></div>
                @endforeach
            </dl>
        </div>
        <div>
            <h2 class="ws-h text-lg font-semibold">{{ __('Visit') }}</h2>
            <ul class="mt-3 grid gap-2 text-sm">
                <li><a href="{{ route('tenant.site.menu') }}" class="hover:underline">{{ __('Order online') }}</a></li>
                <li><a href="{{ route('tenant.site.contact') }}" class="hover:underline">{{ __('Contact & catering') }}</a></li>
                @foreach (\App\Models\TenantPage::query()->where('is_published', true)->where('show_in_footer', true)->orderBy('sort')->get() as $page)<li><a href="{{ route('tenant.site.page', $page->slug) }}" class="hover:underline">{{ $page->title }}</a></li>@endforeach
            </ul>
        </div>
    </div>
    <p class="ws-container border-t border-white/10 py-5 text-xs opacity-70">© {{ now()->year }} {{ tenant()->name }} · {{ __('Powered by :name', ['name' => config('app.name')]) }}</p>
</footer>
