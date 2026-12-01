{{-- Our Featured Food: category pills and diet chips on one row (scrollable on phones), filtered in place.
     Few results stay centred. Without JavaScript every dish shows. --}}
@php
    $pills = $catalog->categories()->take(6);
    $items = $catalog->featured(8)->merge($catalog->items())->unique('id')->take(8)->values();
    $dietKeys = ['v' => 'V', 'vg' => 'VG', 'gf' => 'GF', 'halal' => 'Halal', 'no-nuts' => 'No nuts', 'no-dairy' => 'No dairy'];
@endphp
@if ($items->isNotEmpty())
    <section class="hx-section hx-soft-bg ws-reveal" aria-labelledby="product_tabs-title" id="featured" x-data="{ cat: 'all', diet: '' }">
        <div class="hx-container">
            @include('theme-heritage::partials.title', ['id' => 'product_tabs-title', 'kicker' => __('Most loved'), 'text' => $website->heading('product_tabs', __('Our Featured Desi Food'), 'heading', $site)])
            <div class="hx-mobile-mode">@include('theme-heritage::partials.mode', ['style' => 'pills'])</div>
            <div class="hx-filterbar">
                <div class="hx-pills" role="group" aria-label="{{ __('Filter by category') }}">
                    <button type="button" class="hx-pill-f" :class="cat === 'all' && 'is-active'" :aria-pressed="(cat === 'all').toString()" @click="cat = 'all'">{{ __('All') }}</button>
                    @foreach ($pills as $c)<button type="button" class="hx-pill-f" :class="cat === '{{ $c->id }}' && 'is-active'" :aria-pressed="(cat === '{{ $c->id }}').toString()" @click="cat = '{{ $c->id }}'">{{ $c->name }}</button>@endforeach
                </div>
                <span class="hx-filter-divider" aria-hidden="true"></span>
                <div class="hx-diet" role="group" aria-label="{{ __('Dietary filters') }}">
                    @foreach ($dietKeys as $k => $label)
                        <button type="button" class="hx-diet-chip" :class="diet === '{{ $k }}' && 'is-active'" :aria-pressed="(diet === '{{ $k }}').toString()" @click="diet = diet === '{{ $k }}' ? '' : '{{ $k }}'">{{ __($label) }}</button>
                    @endforeach
                </div>
            </div>
            <div class="hx-grid">
                @foreach ($items as $item)
                    @php($keys = \Illuminate\Support\Js::from(array_column($catalog->tags($item), 'key')))
                    <div class="hx-grid-cell" x-show="(cat === 'all' || cat === '{{ $item->menu_category_id }}') && (diet === '' || (diet === 'no-nuts' ? !{{ $keys }}.includes('has-nuts') : diet === 'no-dairy' ? !{{ $keys }}.includes('has-dairy') : {{ $keys }}.includes(diet)))" x-transition.opacity.duration.250ms>
                        <x-heritage.product-card :item="$item" />
                    </div>
                @endforeach
            </div>
            <p class="mt-10 text-center"><a href="{{ route('tenant.site.menu') }}" class="hx-link">{{ __('View full menu') }} →</a></p>
        </div>
    </section>
@endif
