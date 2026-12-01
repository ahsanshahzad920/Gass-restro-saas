@php
    $comboCategory = (int) $website->setting('combo_category_id', $site) ?: $catalog->categories()->first(fn ($c) => str_contains(mb_strtolower((string) $c->getTranslation('name', 'en', false)), 'combo'))?->id;
    $combos = $comboCategory ? $catalog->inCategory($comboCategory, 3) : collect();
@endphp
@if ($combos->isNotEmpty())
    <section class="ws-section ws-combos ws-reveal" aria-labelledby="combos-title" id="combos">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'combos', 'eyebrow' => __('Best value'), 'title' => __('Combo deals')])
            <div class="grid gap-5 md:grid-cols-3">
                @foreach ($combos as $combo)
                    @php($save = (int) $combo->compare_at_minor - $combo->price_minor)
                    <article class="ws-combo">
                        @if ($save > 0)<span class="ws-sticker">{{ __('Save :amount', ['amount' => $catalog->price($save)]) }}</span>@endif
                        @include('website.partials.img', ['src' => $combo->photoUrl(), 'alt' => $combo->name, 'class' => 'ws-combo-img'])
                        <h3 class="ws-h text-3xl">{{ $combo->name }}</h3>
                        @if ($combo->description)<p class="opacity-80">{{ $combo->description }}</p>@endif
                        <div class="mt-auto flex items-center justify-between gap-3 pt-3"><p class="ws-price text-2xl"><span>{{ $catalog->price($combo->price_minor) }}</span></p>
                            @include('website.partials.add-form', ['item' => $combo, 'class' => 'ws-btn ws-btn-solid', 'label' => e(__('Add combo'))])</div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
@endif
