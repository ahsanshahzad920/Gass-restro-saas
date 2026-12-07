@php
    $aboutImage = $site->getFirstMediaUrl('about_image', 'web') ?: (\App\Models\GalleryImage::query()->with('media')->where('is_visible', true)->orderBy('sort')->first()?->image() ?? $catalog->featured(1)->first()?->photoUrl());
    $cardImages = $site->getMedia('about_cards')->take(3)->map(fn ($m) => $m->getUrl('card'))->values();
    $fallbacks = $catalog->items()->filter(fn ($i) => $i->photoUrl())->skip(3)->take(3)->map->photoUrl()->values();
    $cards = [
        $website->copy('about_card_1', $site),
        $website->copy('about_card_2', $site),
        $website->copy('about_card_3', $site),
    ];
@endphp
<section class="hx-section ws-reveal" aria-labelledby="about-title">
    <div class="hx-container hx-about">
        @include('website.partials.img', ['src' => $aboutImage, 'alt' => __('Inside :name', ['name' => tenant()->name]), 'class' => 'hx-torn-right hx-about-img', 'w' => 640, 'h' => 820])
        <div>
            <p class="hx-kicker">{{ __('Our story') }}</p>
            <h2 id="about-title" class="hx-h2">{{ $website->copy('about_title', $site) }}</h2>
            <p class="mt-5 text-lg">{{ $website->copy('about_text', $site) }}</p>
            <ul class="hx-about-cards">
                @foreach ($cards as $i => $caption)
                    <li>@include('website.partials.img', ['src' => $cardImages[$i] ?? $fallbacks[$i] ?? null, 'alt' => '', 'class' => 'hx-about-card', 'w' => 300, 'h' => 400])<p class="hx-about-caption">{{ $caption }}</p></li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
