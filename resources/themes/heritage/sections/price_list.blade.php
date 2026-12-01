{{-- "We Offer Flexible Prices": dark table photo band, torn notch heading, horizontal set-meal cards
     (plate overlapping the left edge, "Includes" thumbnails, price + saving, "Add combo"). --}}
@php
    $meals = $catalog->items()->where('is_set_meal', true)->take(3)->values();
    $bg = $site->getFirstMediaUrl('flex_bg', 'web');
    $cart = app(\App\Support\Website\SiteCart::class);
@endphp
@if ($meals->isNotEmpty())
    <section class="hx-flex ws-reveal" aria-labelledby="price_list-title" @if ($bg) style="--flex-bg: url('{{ $bg }}')" @endif>
        <div class="hx-notch"><p class="hx-kicker">{{ __('Set meals') }}</p><h2 id="price_list-title" class="hx-h2">{{ $website->heading('price_list', __('We Offer Flexible Prices'), 'heading', $site) }}</h2></div>
        <div class="hx-container hx-meal-grid">
            @foreach ($meals as $meal)
                @php($inc = $catalog->includes($meal))
                @php($modal = json_encode($catalog->modalData($meal), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP))
                <article class="hx-meal" data-open-item="{{ $modal }}">
                    @include('website.partials.img', ['src' => $meal->photoUrl(), 'alt' => $meal->name, 'class' => 'hx-meal-plate', 'w' => 320, 'h' => 320])
                    <div class="hx-meal-body">
                        <h3 class="hx-meal-name"><button type="button" data-open-item="{{ $modal }}">{{ $meal->name }}</button></h3>
                        @if ($inc['parts'] !== [])
                            <p class="hx-includes"><span class="sr-only">{{ __('Includes') }}:</span>
                                @foreach ($inc['parts'] as $part)<span class="hx-inc">@include('website.partials.img', ['src' => $part['image'], 'alt' => '', 'class' => 'hx-inc-img', 'w' => 48, 'h' => 48])<span>{{ $part['name'] }}</span></span>@endforeach
                            </p>
                        @endif
                        <p class="hx-meal-price"><strong>{{ $catalog->price($meal->price_minor) }}</strong>@if ($inc['saving'] > 0)<span class="hx-save">{{ __('Save :amount', ['amount' => $catalog->price($inc['saving'])]) }}</span>@endif</p>
                        @if ($cart->needsChoice($meal))
                            <button type="button" class="hx-btn w-full" data-open-item="{{ $modal }}">{{ __('Add combo') }}</button>
                        @else
                            @include('website.partials.add-form', ['item' => $meal, 'formClass' => 'w-full', 'class' => 'hx-btn w-full', 'label' => e(__('Add combo'))])
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endif
