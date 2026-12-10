{{-- Category tiles. A category with no photo gets a plain dark tile with its initial: the shared
     plate illustration is drawn for light themes and reads as a face on these grounds. --}}
@if ($catalog->categories()->isNotEmpty())
    <section class="ws-section ws-categories" aria-labelledby="categories-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'categories', 'eyebrow' => __('Our menu'), 'title' => __('Browse by category'), 'arrows' => $catalog->categories()->count() > 4])
            <div class="ws-track" style="--ws-slide: 9.5rem" x-ref="track">
                @foreach ($catalog->categories() as $category)
                    <a href="{{ route('tenant.site.menu') }}#cat-{{ $category->id }}" class="group grid w-32 justify-items-center gap-3 text-center">
                        @php($photo = $category->photoUrl() ?? $catalog->inCategory($category->id)->map->photoUrl()->filter()->first())
                        @if ($photo)
                            <img src="{{ $photo }}" alt="" loading="lazy" decoding="async" width="256" height="256"
                                 class="ws-sb-cat-img transition group-hover:scale-105">
                        @else
                            <span class="ws-sb-cat-tile transition group-hover:scale-105" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $category->name, 0, 1)) }}</span>
                        @endif
                        <span class="font-semibold">{{ $category->name }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
