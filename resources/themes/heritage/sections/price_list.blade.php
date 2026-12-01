{{-- "We Offer Flexible Prices": full-bleed table photo with a dark overlay, a torn paper notch for the
     heading, and three set-meal cards (products flagged "Set meal"). --}}
@php
    $meals = $catalog->items()->where('is_set_meal', true)->take(3)->values();
    $bg = $site->getFirstMediaUrl('flex_bg', 'web') ?: ($catalog->items()->filter(fn ($i) => $i->photoUrl())->last()?->photoUrl());
@endphp
@if ($meals->isNotEmpty())
    <section class="hx-flex ws-reveal" aria-labelledby="price_list-title" style="--flex-bg: url('{{ $bg }}')">
        <div class="hx-notch"><h2 id="price_list-title" class="hx-h2">{{ $website->heading('price_list', __('We Offer Flexible Prices'), 'heading', $site) }}</h2></div>
        <div class="hx-container hx-flex-grid">
            @foreach ($meals as $meal)
                @php($modal = json_encode($catalog->modalData($meal), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP))
                <article class="hx-meal">
                    <h3 class="hx-meal-name">{{ $meal->name }}</h3>
                    <div class="hx-frame hx-frame-sm"><div class="hx-frame-inner">@include('website.partials.img', ['src' => $meal->photoUrl(), 'alt' => $meal->name, 'class' => 'hx-dish', 'w' => 320, 'h' => 320])</div>
                        @if (app(\App\Support\Website\SiteCart::class)->needsChoice($meal))
                            <a href="{{ $catalog->addUrl($meal) }}" data-open-item="{{ $modal }}" class="hx-add"><x-ui.icon name="shopping-bag" class="size-4" />{{ __('Add to Cart') }}</a>
                        @else
                            @include('website.partials.add-form', ['item' => $meal, 'formClass' => 'hx-add-form', 'class' => 'hx-add', 'label' => (string) \App\Support\Design\Icon::svg('shopping-bag', 'size-4', null).e(__('Add to Cart'))])
                        @endif
                    </div>
                    <p class="hx-card-price mt-8">{{ $catalog->price($meal->price_minor) }}@if ((int) $meal->compare_at_minor > $meal->price_minor)<s>{{ $catalog->price((int) $meal->compare_at_minor) }}</s>@endif</p>
                </article>
            @endforeach
        </div>
    </section>
@endif
