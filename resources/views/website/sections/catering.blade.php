{{-- Catering & events (heritage) / Party & bulk orders (dessert): a band leading to the contact form. --}}
<section class="ws-catering ws-reveal" aria-labelledby="catering-title">
    <div class="ws-container flex flex-wrap items-center justify-between gap-6 py-12">
        <div class="max-w-2xl">
            <h2 id="catering-title" class="ws-title">{{ $website->heading('catering', $website->setting('catering_title', $site) ?? ($theme->variants['catering'] ?? __('Catering & events')), 'heading', $site) }}</h2>
            <p class="mt-2 opacity-90">{{ $website->setting('catering_text', $site) ?? __('Weddings, offices and family celebrations: tell us the date and the number of guests.') }}</p>
        </div>
        <a href="{{ route('tenant.site.contact', ['subject' => $theme->variants['catering_cta'] ?? __('Catering quote')]) }}" class="ws-btn ws-btn-solid">{{ $theme->variants['catering_cta'] ?? __('Get a catering quote') }}</a>
    </div>
</section>
