{{-- Offer + sale: the first active promo banner (title, text, coupon, image, end date) on a torn-paper
     card, next to a 2-up slider of discounted dishes. Hidden when there is no active offer. --}}
@php
    $offer = \App\Models\SiteBlock::query()->shown('promo')->with('media')->get()->first(fn ($p) => ! $p->ends_at?->isPast());
    $sale = $catalog->items()->filter(fn ($i) => (int) $i->compare_at_minor > $i->price_minor)->values();
@endphp
@if ($offer)
    <section class="hx-section ws-reveal" aria-labelledby="offer-title">
        <div class="hx-container hx-offer-grid">
            <div class="hx-offer hx-torn" style="--offer-img: url('{{ $offer->image() ?? $catalog->featured(1)->first()?->photoUrl() }}')">
                <div class="hx-offer-inner">
                    <p class="hx-eyebrow">{{ $offer->meta['badge'] ?? __('We provide regular deals and offers') }}</p>
                    <h3 id="offer-title" class="hx-h3">{{ $offer->title }}</h3>
                    @if ($offer->subtitle)<p class="mt-3">{{ $offer->subtitle }}</p>@endif
                    @if ($code = $offer->meta['coupon'] ?? null)<p class="mt-3 text-sm">{{ __('Use code') }} <strong class="hx-code">{{ $code }}</strong></p>@endif
                    <a href="{{ $offer->link ?: route('tenant.site.menu') }}" class="hx-btn mt-6">{{ $offer->link_label ?: __('Get Discount Now') }}</a>
                </div>
            </div>
            @if ($sale->isNotEmpty())
                <div class="min-w-0" x-data="wsSlider()" @keydown="keys($event)">
                    <div class="flex items-center justify-between gap-4">
                        <h2 class="hx-h3">{{ $website->setting('sale_title', $site) ?? $offer->meta['collection'] ?? __('Anniversary sale') }}</h2>
                        <a href="{{ route('tenant.site.menu') }}" class="hx-btn hx-btn-outline hx-btn-sm">{{ __('Show All') }}</a>
                    </div>
                    <div class="ws-track hx-sale-track mt-8" x-ref="track" tabindex="0" aria-label="{{ __('Dishes on sale, scroll sideways') }}">
                        @foreach ($sale as $item)<x-heritage.product-card :item="$item" />@endforeach
                    </div>
                    @include('theme-heritage::partials.dots', ['count' => $sale->count()])
                </div>
            @endif
        </div>
    </section>
@endif
