{{-- Our Featured Food: pickup/delivery toggle, category pills + diet chips (client-side, fade), 8 dishes.
     Without JavaScript every dish simply shows. --}}
@php
    $pills = $catalog->categories()->take(6);
    $items = $catalog->featured(8)->merge($catalog->items())->unique('id')->take(8)->values();
@endphp
@if ($items->isNotEmpty())
    <section class="hx-section hx-soft-bg ws-reveal" aria-labelledby="product_tabs-title" id="featured" x-data="{ cat: 'all', diet: '' }">
        <div class="hx-container">
            <h2 id="product_tabs-title" class="hx-h2 text-center">{{ $website->heading('product_tabs', __('Our Featured Desi Food'), 'heading', $site) }}</h2>
            <div class="mt-6 flex justify-center">@include('website.partials.order-mode')</div>
            <div class="hx-pills" role="group" aria-label="{{ __('Filter by category') }}">
                <button type="button" class="hx-pill-f" :class="cat === 'all' && 'is-active'" :aria-pressed="(cat === 'all').toString()" @click="cat = 'all'">{{ __('All') }}</button>
                @foreach ($pills as $c)<button type="button" class="hx-pill-f" :class="cat === '{{ $c->id }}' && 'is-active'" :aria-pressed="(cat === '{{ $c->id }}').toString()" @click="cat = '{{ $c->id }}'">{{ $c->name }}</button>@endforeach
            </div>
            <div class="hx-diet" role="group" aria-label="{{ __('Dietary filters') }}">
                @foreach (['v' => 'V', 'vg' => 'VG', 'gf' => 'GF', 'halal' => 'Halal', 'no-nuts' => 'No nuts', 'no-dairy' => 'No dairy'] as $k => $label)
                    <button type="button" class="hx-diet-chip" :class="diet === '{{ $k }}' && 'is-active'" :aria-pressed="(diet === '{{ $k }}').toString()" @click="diet = diet === '{{ $k }}' ? '' : '{{ $k }}'">{{ __($label) }}</button>
                @endforeach
            </div>
            <div class="hx-grid">
                @foreach ($items as $item)
                    @php($keys = array_column($catalog->tags($item), 'key'))
                    <div x-show="(cat === 'all' || cat === '{{ $item->menu_category_id }}') && (diet === '' || {{ \Illuminate\Support\Js::from($keys) }}.includes(diet) || (diet === 'no-nuts' && !{{ \Illuminate\Support\Js::from($keys) }}.includes('has-nuts')) || (diet === 'no-dairy' && !{{ \Illuminate\Support\Js::from($keys) }}.includes('has-dairy')))" x-transition.opacity.duration.250ms>
                        <x-heritage.product-card :item="$item" />
                    </div>
                @endforeach
            </div>
            <p class="mt-10 text-center"><a href="{{ route('tenant.site.menu') }}" class="hx-link">{{ __('View full menu') }} →</a></p>
        </div>
    </section>
@endif
