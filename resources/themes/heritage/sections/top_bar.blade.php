@php($languages = \App\Filament\Restaurant\Concerns\Translatable::languages())
<div class="hx-topbar">
    <div class="hx-container flex h-10 items-center justify-between gap-4">
        <p class="hidden items-center gap-4 md:flex">
            <span class="inline-flex items-center gap-1.5"><x-ui.icon name="clock" class="size-4" />{{ $website->setting('delivery_note', $site) ?? __('Fast pickup in :n min', ['n' => $website->setting('pickup_minutes', $site) ?? 20]) }}</span>
            @if ($email = $website->setting('email', $site))<a href="mailto:{{ $email }}" class="inline-flex items-center gap-1.5 hover:underline"><x-ui.icon name="mail" class="size-4" />{{ $email }}</a>@endif
        </p>
        <p class="mx-auto truncate font-semibold md:mx-0">{{ $website->heading('top_bar', $website->setting('promo_bar_text', $site) ?? $website->setting('promo_text', $site) ?? __('Order online for pickup or delivery'), 'text', $site) }}</p>
        <div class="hidden items-center gap-4 md:flex">
            @if (count($languages) > 1)
                <label class="inline-flex items-center gap-1"><x-ui.icon name="languages" class="size-4" /><span class="sr-only">{{ __('Language') }}</span>
                    <select class="bg-transparent font-semibold" onchange="location.href=this.value">@foreach ($languages as $code)<option value="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" @selected(app()->getLocale() === $code) class="text-black">{{ strtoupper($code) }}</option>@endforeach</select></label>
            @endif
            <a href="{{ auth('customer')->check() ? route('tenant.account') : route('tenant.login') }}" class="inline-flex items-center gap-1.5 hover:underline"><x-ui.icon name="user" class="size-4" />{{ auth('customer')->check() ? __('My account') : __('Login') }}</a>
        </div>
    </div>
</div>
