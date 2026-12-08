{{-- Top bar: announcement (Sections › Top bar › Text), support email, coupon line (Sections › Top bar › Small text). --}}
@php
    $note = $website->heading('top_bar', $website->setting('delivery_note', $site) ?? $website->setting('promo_bar_text', $site) ?? '', 'text', $site);
    $coupon = $website->heading('top_bar', $website->setting('promo_text', $site) ?? '', 'subheading', $site);
    $email = $website->setting('email', $site);
@endphp
@if ($note !== '' || $coupon !== '' || $email)
    <div class="dz-topbar">
        <div class="ws-container dz-topbar-row">
            @if ($note !== '')<p class="inline-flex items-center gap-2"><x-ui.icon name="truck" class="size-4 shrink-0" /><span class="truncate">{{ $note }}</span></p>@endif
            @if ($coupon !== '')<p class="dz-topbar-coupon">{{ $coupon }}</p>@endif
            @if ($email)<a href="mailto:{{ $email }}" class="hidden items-center gap-2 hover:underline md:inline-flex"><x-ui.icon name="mail" class="size-4" />{{ $email }}</a>@endif
        </div>
    </div>
@endif
