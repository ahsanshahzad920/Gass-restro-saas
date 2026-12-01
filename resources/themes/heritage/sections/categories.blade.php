{{-- Category rail: round photos; the active one (by hash) gets a saffron ring. --}}
@if ($catalog->categories()->isNotEmpty())
    <section class="ws-section ws-heritage-cats ws-reveal" aria-labelledby="categories-title">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'categories', 'eyebrow' => __('Explore'), 'title' => __('Something for every craving'), 'center' => true])
            <nav class="ws-cat-rail" aria-label="{{ __('Menu categories') }}">
                @foreach ($catalog->categories() as $category)
                    <a href="#cat-{{ $category->id }}" class="ws-cat" x-data :class="location.hash === '#cat-{{ $category->id }}' && 'is-active'" @hashchange.window="$el.classList.toggle('is-active', location.hash === '#cat-{{ $category->id }}')">
                        <span class="ws-cat-ring">@include('website.partials.img', ['src' => $category->photoUrl() ?? $catalog->inCategory($category->id, 1)->first()?->photoUrl(), 'alt' => '', 'class' => 'ws-cat-img', 'w' => 200, 'h' => 200])</span>
                        <span class="font-semibold">{{ $category->name }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
        @include('theme-heritage::partials.divider')
    </section>
@endif
