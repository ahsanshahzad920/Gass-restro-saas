@php
    $aboutImage = $site->getFirstMediaUrl('about_image', 'web') ?: (\App\Models\GalleryImage::query()->with('media')->where('is_visible', true)->orderBy('sort')->first()?->image() ?? $catalog->featured(1)->first()?->photoUrl());
    $cardImages = $site->getMedia('about_cards')->take(3)->map(fn ($m) => $m->getUrl('card'))->values();
    $fallbacks = $catalog->items()->filter(fn ($i) => $i->photoUrl())->skip(3)->take(3)->map->photoUrl()->values();
    $cards = [
        $website->setting('about_card_1', $site) ?? __('Online Ordering & Delivery'),
        $website->setting('about_card_2', $site) ?? __('Fresh, Halal Ingredients'),
        $website->setting('about_card_3', $site) ?? __('Table Reservations'),
    ];
@endphp
<section class="hx-section ws-reveal" aria-labelledby="about-title">
    <div class="hx-container hx-about">
        @include('website.partials.img', ['src' => $aboutImage, 'alt' => __('Inside :name', ['name' => tenant()->name]), 'class' => 'hx-torn-right hx-about-img', 'w' => 640, 'h' => 820])
        <div>
            <p class="hx-kicker">{{ __('Our story') }}</p>
            <h2 id="about-title" class="hx-h2">{{ $website->setting('about_title', $site) ?? __('Discover the Real Taste of the Desi Kitchen') }}</h2>
            <p class="mt-5 text-lg">{{ $website->setting('about_text', $site) ?? ($site->about ? \Illuminate\Support\Str::limit((string) $site->about, 320) : __('Every dish starts with spices we toast and grind ourselves, meat from trusted halal butchers and recipes handed down for generations.')) }}</p>
            <ul class="hx-about-cards">
                @foreach ($cards as $i => $caption)
                    <li>@include('website.partials.img', ['src' => $cardImages[$i] ?? $fallbacks[$i] ?? null, 'alt' => '', 'class' => 'hx-about-card', 'w' => 300, 'h' => 400])<p class="hx-about-caption">{{ $caption }}</p></li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
