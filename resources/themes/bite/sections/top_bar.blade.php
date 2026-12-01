{{-- Bite top bar: email, phone, socials, language, login and the cart on a dark strip. --}}
@php($languages = \App\Filament\Restaurant\Concerns\Translatable::languages())
@php($cartCount = (int) session('site.cart_count', 0))
<div class="ws-topbar text-sm">
    <div class="ws-container flex flex-wrap items-center justify-between gap-x-6 gap-y-1 py-2">
        <div class="flex flex-wrap items-center gap-x-5 gap-y-1">
            @if ($email = $website->setting('email', $site))<a href="mailto:{{ $email }}" class="inline-flex items-center gap-1.5 hover:underline"><x-ui.icon name="mail" class="size-4" />{{ $email }}</a>@endif
            @if ($phone = $website->setting('phone', $site))<a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="inline-flex items-center gap-1.5 hover:underline"><x-ui.icon name="phone" class="size-4" />{{ $phone }}</a>@endif
            @if ($promo = $website->setting('promo_text', $site))<span class="font-semibold text-[var(--ws-primary)]">{{ $promo }}</span>@endif
        </div>
        <div class="flex items-center gap-4">
            @include('website.partials.socials')
            @if (count($languages) > 1)
                <label class="inline-flex items-center gap-1"><x-ui.icon name="languages" class="size-4" /><span class="sr-only">{{ __('Language') }}</span>
                    <select class="bg-transparent font-semibold" onchange="location.href=this.value">
                        @foreach ($languages as $code)<option value="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" @selected(app()->getLocale() === $code) class="text-black">{{ strtoupper($code) }}</option>@endforeach
                    </select></label>
            @endif
            <a href="{{ auth('customer')->check() ? route('tenant.account') : route('tenant.login') }}" class="inline-flex items-center gap-1.5 font-semibold hover:underline"><x-ui.icon name="user" class="size-4" />{{ auth('customer')->check() ? __('My account') : __('Login') }}</a>
            <a href="{{ route('tenant.site.menu') }}" class="relative inline-flex items-center gap-1.5 font-semibold" aria-label="{{ trans_choice('Cart, :n item|Cart, :n items', $cartCount, ['n' => $cartCount]) }}"><x-ui.icon name="shopping-bag" class="size-4" /><span class="tabular-nums">{{ $cartCount }}</span></a>
        </div>
    </div>
</div>
