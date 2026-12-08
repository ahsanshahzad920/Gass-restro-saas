{{-- Offer + sale: the first active promo banner (title, text, coupon, image, end date) on a torn-paper
     card with a live countdown and a copy-the-code chip, next to a slider of discounted dishes. --}}
@php
    $offer = \App\Models\SiteBlock::query()->shown('promo')->with('media')->get()->first(fn ($p) => ! $p->ends_at?->isPast());
    if (! $offer && ($website->sectionRow('promo_banners', $site)['heading'] ?? []) !== []) {
        $offer = new \App\Models\SiteBlock(['title' => $website->heading('promo_banners', __('Explore our menu and get 20% discount'), 'heading', $site), 'subtitle' => $website->heading('promo_banners', '', 'text', $site), 'link' => $website->link('promo_banners', '', 'link', $site), 'link_label' => $website->heading('promo_banners', '', 'button', $site), 'meta' => ['badge' => $website->heading('promo_banners', __('We provide regular deals and offers'), 'subheading', $site)]]);
    }
    $sale = $catalog->items()->filter(fn ($i) => (int) $i->compare_at_minor > $i->price_minor)->values();
@endphp
@if ($offer)
    <section class="hx-section ws-reveal" aria-labelledby="offer-title">
        <div class="hx-container hx-offer-grid">
            <div class="hx-offer hx-torn" style="--offer-img: url('{{ $offer->image() ?? $catalog->featured(1)->first()?->photoUrl() }}')">
                <div class="hx-offer-inner">
                    <p class="hx-kicker">{{ $offer->meta['badge'] ?? __('We provide regular deals and offers') }}</p>
                    <h3 id="offer-title" class="hx-h3">{{ $offer->title }}</h3>
                    @if ($offer->subtitle)<p class="mt-3">{{ $offer->subtitle }}</p>@endif
                    @if ($offer->ends_at)
                        <p class="hx-ends" x-data="wsCountdown(@js($offer->ends_at->toIso8601String()))" role="timer" aria-label="{{ __('Offer ends :date', ['date' => $offer->ends_at->isoFormat('LLL')]) }}">
                            <x-ui.icon name="clock" class="size-4" /><span>{{ __('Ends in') }}</span> <strong x-text="`${d}d ${h}h ${m}m`">{{ now()->diffInDays($offer->ends_at) }}d</strong>
                        </p>
                    @endif
                    @if ($code = $offer->meta['coupon'] ?? null)
                        <button type="button" class="hx-coupon" data-copy="{{ $code }}" data-copied="{{ __('Copied ✓') }}" aria-label="{{ __('Copy code :code', ['code' => $code]) }}"><strong>{{ $code }}</strong> · <span data-copy-label>{{ __('Copy') }}</span></button>
                    @endif
                    <a href="{{ $offer->link ?: route('tenant.site.menu') }}" class="hx-btn mt-6">{{ $offer->link_label ?: __('Get Discount Now') }}</a>
                </div>
            </div>
            @if ($sale->isNotEmpty())
                <div class="min-w-0" x-data="wsSlider()" @keydown="keys($event)">
                    <div class="flex items-end justify-between gap-4">
                        <div><p class="hx-kicker">{{ __('This week') }}</p><h2 class="hx-h3">{{ $website->setting('sale_title', $site) ?? $offer->meta['collection'] ?? __('Anniversary sale') }}</h2></div>
                        <a href="{{ route('tenant.site.menu') }}" class="hx-btn hx-btn-outline hx-btn-sm">{{ __('Show All') }}</a>
                    </div>
                    <div class="ws-track hx-sale-track" x-ref="track" tabindex="0" aria-label="{{ __('Dishes on sale, scroll sideways') }}">
                        @foreach ($sale as $item)<x-heritage.product-card :item="$item" />@endforeach
                    </div>
                    @include('theme-heritage::partials.dots', ['count' => $sale->count()])
                </div>
            @endif
        </div>
    </section>
@endif
