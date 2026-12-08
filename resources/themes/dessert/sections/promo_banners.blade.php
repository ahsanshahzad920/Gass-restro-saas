{{-- Two promo cards (Website › Promo banners, image 900×600): the first on a drip-edged doodle card, the second over its photo. --}}
@php($promos = \App\Models\SiteBlock::query()->shown('promo')->with('media')->get()->filter(fn ($p) => ! $p->ends_at?->isPast())->take(2)->values())
@if ($promos->isNotEmpty())
    <section class="dz-section ws-reveal" aria-label="{{ $website->heading('promo_banners', __('Offers'), 'heading', $site) }}">
        <div @class(['ws-container dz-promos', 'is-single' => $promos->count() === 1])>
            @foreach ($promos as $k => $promo)
                @php($img = $promo->image())
                <article @class(['dz-promo', 'dz-promo-drip dz-doodle' => $k === 0, 'dz-promo-photo' => $k === 1])>
                    @if ($k === 1 && $img)<img src="{{ $img }}" alt="" class="dz-promo-bg" width="900" height="600" loading="lazy" decoding="async">@endif
                    <div class="dz-promo-body">
                        <p class="dz-kicker">{{ $promo->meta['badge'] ?? __('Special offer') }}</p>
                        <h3 class="dz-h3">{{ $promo->title }}</h3>
                        @if ($promo->subtitle)<p class="mt-3">{{ $promo->subtitle }}</p>@endif
                        @if ($code = $promo->meta['coupon'] ?? null)<p class="dz-code">{{ __('Code') }} <strong>{{ $code }}</strong></p>@endif
                        <a href="{{ $promo->link ?: route('tenant.site.menu') }}" @class(['dz-btn mt-6', 'dz-btn-cream' => $k === 1])>{{ $promo->link_label ?: __('Get discount now') }}</a>
                    </div>
                    @if ($k === 0 && $img)<img src="{{ $img }}" alt="" class="dz-promo-side" width="600" height="600" loading="lazy" decoding="async">@endif
                </article>
            @endforeach
        </div>
    </section>
@endif
