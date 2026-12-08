{{-- Featured items with category tabs: "All" + categories (active = caramel), 4-column grid. Without JavaScript every item shows. --}}
@php
    $pills = $catalog->categories()->take(6);
    $items = $catalog->featured(8)->merge($catalog->items())->unique('id')->take(12)->values();
@endphp
@if ($items->isNotEmpty())
    <section class="dz-section ws-reveal" aria-labelledby="product_tabs-title" id="featured" x-data="{ cat: 'all' }">
        <div class="ws-container">
            @include('theme-dessert::partials.title', ['id' => 'product_tabs-title', 'kicker' => $website->heading('product_tabs', __('Fresh from the counter'), 'subheading', $site), 'text' => $website->heading('product_tabs', __('Featured items'), 'heading', $site)])
            <div class="dz-tabs" role="group" aria-label="{{ __('Filter by category') }}">
                <button type="button" class="dz-tab" :class="cat === 'all' && 'is-active'" :aria-pressed="(cat === 'all').toString()" @click="cat = 'all'">{{ __('All') }}</button>
                @foreach ($pills as $c)<button type="button" class="dz-tab" :class="cat === '{{ $c->id }}' && 'is-active'" :aria-pressed="(cat === '{{ $c->id }}').toString()" @click="cat = '{{ $c->id }}'">{{ $c->name }}</button>@endforeach
            </div>
            <div class="dz-grid">
                @foreach ($items as $item)
                    <div x-show="cat === 'all' || cat === '{{ $item->menu_category_id }}'" x-transition.opacity.duration.250ms><x-dessert.product-card :item="$item" /></div>
                @endforeach
            </div>
            <p class="mt-10 text-center"><a href="{{ $website->link('product_tabs', route('tenant.site.menu'), 'link', $site) }}" class="dz-btn">{{ $website->heading('product_tabs', __('View full menu'), 'button', $site) }}</a></p>
        </div>
    </section>
@endif
