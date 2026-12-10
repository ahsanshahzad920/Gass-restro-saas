{{-- Parties & catering: two cards, then one enquiry form that lands in Website → Contact messages.
     The form is anonymous on a cached page, so it carries a honeypot instead of a CSRF token and the
     route is throttled; the owner can switch it off and keep the cards. --}}
@php
    // The band's own heading comes from `heading`; each card has its own title and text, so nothing
    // is printed twice.
    $cards = [
        ['key' => 'party_image', 'title' => $website->heading('catering', __('Book a party'), 'button', $site), 'text' => $website->heading('catering', '', 'text', $site)],
        ['key' => 'catering_image', 'title' => $website->heading('catering', __('Catering'), 'button2', $site), 'text' => $website->heading('catering', '', 'subheading', $site)],
    ];
    $form = $website->flag('enquiry_on', true, $site);
    $types = \App\Http\Controllers\Site\WebsiteFormController::EVENT_TYPES;
@endphp
<section class="ws-section ws-reveal" aria-labelledby="catering-title" id="parties">
    <div class="ws-container">
        @include('website.partials.heading', [
            'key' => 'catering',
            'eyebrow' => __('Big tables welcome'),
            'title' => $theme->variants['catering'] ?? __('Parties & catering'),
        ])
        <div class="grid gap-5 md:grid-cols-2">
            @foreach ($cards as $card)
                @php($photo = $website->images($card['key'], 'web', $site)[0] ?? null)
                @if ($photo)
                    <article class="ws-sb-photo flex min-h-72 items-end p-6">
                        <img src="{{ $photo['src'] }}" srcset="{{ $photo['srcset'] }}" sizes="(min-width: 768px) 32rem, 100vw"
                             alt="{{ $photo['alt'] }}" loading="lazy" decoding="async" width="1280" height="860">
                        <div class="ws-sb-photo-body">
                            <h3 class="text-3xl font-normal">{{ $card['title'] }}</h3>
                            @if ($card['text'])<p class="mt-2 max-w-sm">{{ $card['text'] }}</p>@endif
                        </div>
                    </article>
                @else
                    {{-- No image uploaded: a compact text card instead of an empty dark box. --}}
                    <article class="ws-card flex flex-col justify-center gap-2 p-6">
                        <span class="ws-eyebrow">{{ __('Big tables welcome') }}</span>
                        <h3 class="text-3xl font-normal">{{ $card['title'] }}</h3>
                        @if ($card['text'])<p class="max-w-sm">{{ $card['text'] }}</p>@endif
                    </article>
                @endif
            @endforeach
        </div>

        @if ($form)
            <div class="ws-card mt-8 p-6 sm:p-8">
                <h3 class="text-2xl font-normal">{{ __('Tell us about your event') }}</h3>
                <p class="mt-1">{{ __('We will call you back with a quote.') }}</p>
                @if (session('enquired'))
                    <p class="mt-5 rounded-[var(--ws-radius-sm)] bg-[var(--color-primary-soft)] p-4 text-[var(--color-on-primary-soft)]" role="status">{{ session('enquired') }}</p>
                @endif
                <form method="post" action="{{ route('tenant.site.enquiry') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
                    {{-- Honeypot: a real guest never fills this in. --}}
                    <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
                    <label class="grid gap-1"><span class="font-medium">{{ __('Name') }}</span>
                        <input type="text" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="120" class="ws-input" required></label>
                    <label class="grid gap-1"><span class="font-medium">{{ __('Phone') }}</span>
                        <input type="tel" name="phone" value="{{ old('phone') }}" autocomplete="tel" maxlength="32" class="ws-input" required></label>
                    <label class="grid gap-1"><span class="font-medium">{{ __('Email') }}</span>
                        <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" maxlength="160" class="ws-input" required></label>
                    <label class="grid gap-1"><span class="font-medium">{{ __('Date') }}</span>
                        <input type="date" name="date" value="{{ old('date') }}" min="{{ now()->toDateString() }}" class="ws-input"></label>
                    <label class="grid gap-1"><span class="font-medium">{{ __('Guests') }}</span>
                        <input type="number" name="guests" value="{{ old('guests') }}" min="1" max="2000" inputmode="numeric" class="ws-input"></label>
                    <label class="grid gap-1"><span class="font-medium">{{ __('Event type') }}</span>
                        <select name="event_type" class="ws-input" required>
                            @foreach ($types as $value => $label)
                                <option value="{{ $value }}" @selected(old('event_type') === $value)>{{ __($label) }}</option>
                            @endforeach
                        </select></label>
                    <label class="grid gap-1 sm:col-span-2"><span class="font-medium">{{ __('Message') }}</span>
                        <textarea name="message" rows="3" maxlength="3000" class="ws-input">{{ old('message') }}</textarea></label>
                    @if ($errors->any())
                        <ul class="ws-error sm:col-span-2 rounded-[var(--ws-radius-sm)] border border-current/30 p-3 text-sm" role="alert">
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    @endif
                    <button type="submit" class="ws-btn ws-btn-solid sm:col-span-2">{{ $theme->variants['catering_cta'] ?? __('Send enquiry') }}</button>
                </form>
            </div>
        @else
            <a href="{{ route('tenant.site.contact') }}" class="ws-btn ws-btn-solid mt-8">{{ $theme->variants['catering_cta'] ?? __('Get in touch') }}</a>
        @endif
    </div>
</section>
