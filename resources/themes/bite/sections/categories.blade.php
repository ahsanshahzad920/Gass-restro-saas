{{-- Bite categories: square white cards in a carousel. --}}
@if ($catalog->categories()->isNotEmpty())
    <section class="ws-section ws-categories" aria-labelledby="categories-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'categories', 'eyebrow' => __('Categories'), 'title' => __('What are you craving?'), 'arrows' => $catalog->categories()->count() > 4])
            <div class="ws-track" style="--ws-slide: 11rem" x-ref="track">
                @foreach ($catalog->categories() as $category)
                    <a href="{{ route('tenant.site.menu') }}#cat-{{ $category->id }}" class="ws-bite-cat group grid aspect-square content-center justify-items-center gap-3 p-4 text-center">
                        @include('website.partials.img', ['src' => $category->photoUrl(), 'alt' => '', 'class' => 'aspect-square w-24 rounded-full object-cover transition group-hover:scale-110', 'w' => 192, 'h' => 192])
                        <span class="font-bold uppercase tracking-wide">{{ $category->name }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
