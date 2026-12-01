{{-- The full menu with filter chips. Chips are links (?diet=v,hot) so it filters without JavaScript;
     website.js filters in place when it can. --}}
@php
    $active = array_values(array_intersect(explode(',', (string) request()->query('diet')), array_keys(\App\Support\Website\Catalog::FILTERS)));
    $items = $active === [] ? $catalog->items() : $catalog->filtered($active);
    $byCategory = $items->groupBy('menu_category_id');
@endphp
<section class="ws-section ws-menu" aria-labelledby="menu_grid-title" id="menu">
    <div class="ws-container">
        @include('website.partials.heading', ['key' => 'menu_grid', 'eyebrow' => __('Our menu'), 'title' => __('Something for everyone')])
        @include('website.partials.order-mode')
        <nav class="ws-chips" aria-label="{{ __('Filter the menu') }}" data-filters>
            <a href="{{ request()->fullUrlWithoutQuery('diet') }}#menu" class="ws-chip-btn {{ $active === [] ? 'is-active' : '' }}" data-filter="" @if ($active === []) aria-current="true" @endif>{{ __('All') }}</a>
            @foreach (\App\Support\Website\Catalog::FILTERS as $key => $label)
                @php($next = in_array($key, $active, true) ? array_diff($active, [$key]) : [...$active, $key])
                <a href="{{ request()->fullUrlWithQuery(['diet' => implode(',', $next) ?: null]) }}#menu" class="ws-chip-btn {{ in_array($key, $active, true) ? 'is-active' : '' }}" data-filter="{{ $key }}" @if (in_array($key, $active, true)) aria-current="true" @endif>{{ __($label) }}</a>
            @endforeach
        </nav>
        @if ($note = \App\Support\Website\Website::priceNote())<p class="mt-2 text-sm opacity-75">{{ __('All prices :note.', ['note' => $note]) }}</p>@endif
        <p data-filter-empty hidden class="mt-6 opacity-80">{{ __('Nothing matches these filters.') }}</p>
        @forelse ($catalog->categories() as $category)
            @if ($byCategory->has($category->id))
                <div class="ws-menu-group" id="cat-{{ $category->id }}">
                    <h3 class="ws-h ws-menu-cat">{{ $category->name }}</h3>
                    <div class="ws-menu-grid">@foreach ($byCategory[$category->id] as $item)@include('website.partials.item', ['item' => $item])@endforeach</div>
                </div>
            @endif
        @empty
            <p class="mt-6 opacity-80">{{ __('Our menu is on its way.') }}</p>
        @endforelse
    </div>
</section>
