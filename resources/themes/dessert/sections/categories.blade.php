{{-- Category bubbles: pastel blobs with item counts. --}}
@if ($catalog->categories()->isNotEmpty())
    @php($pastels = ['#FFD6E4', '#BFF3E0', '#FFE9A8', '#CFE8FF', '#E6DDFF', '#FFE0CC'])
    <section class="ws-section ws-dessert-cats ws-reveal" aria-labelledby="categories-title">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'categories', 'eyebrow' => __('Pick your treat'), 'title' => __('What are you craving?'), 'center' => true])
            <nav class="flex flex-wrap justify-center gap-4" aria-label="{{ __('Menu categories') }}">
                @foreach ($catalog->categories() as $i => $category)
                    <a href="#cat-{{ $category->id }}" class="ws-bubble-cat" style="--blob: {{ $pastels[$i % count($pastels)] }}; --r: {{ ['58% 42% 55% 45% / 45% 55% 45% 55%', '42% 58% 45% 55% / 55% 45% 55% 45%', '50% 50% 60% 40% / 40% 60% 40% 60%'][$i % 3] }}">
                        @include('website.partials.img', ['src' => $category->photoUrl() ?? $catalog->inCategory($category->id, 1)->first()?->photoUrl(), 'alt' => '', 'class' => 'ws-bubble-img', 'w' => 200, 'h' => 200])
                        <strong>{{ $category->name }}</strong>
                        <span>{{ trans_choice(':n treat|:n treats', $n = $catalog->inCategory($category->id, 99)->count(), ['n' => $n]) }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
    </section>
@endif
