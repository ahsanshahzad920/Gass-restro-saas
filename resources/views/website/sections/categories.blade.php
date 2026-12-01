@if ($catalog->categories()->isNotEmpty())
    <section class="ws-section ws-categories" aria-labelledby="categories-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'categories', 'eyebrow' => __('Our menu'), 'title' => __('Browse by category'), 'arrows' => $catalog->categories()->count() > 4])
            <div class="ws-track" style="--ws-slide: 9.5rem" x-ref="track">
                @foreach ($catalog->categories() as $category)
                    <a href="{{ route('tenant.site.menu') }}#cat-{{ $category->id }}" class="ws-category group grid justify-items-center gap-3 text-center">
                        @include('website.partials.img', ['src' => $category->photoUrl(), 'alt' => '', 'class' => 'ws-category-img aspect-square w-32 object-cover transition group-hover:scale-105', 'w' => 256, 'h' => 256])
                        <span class="font-semibold">{{ $category->name }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
