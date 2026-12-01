{{-- Scoop categories: photos cut into scallop, arch and blob shapes on pastel cards. --}}
@if ($catalog->categories()->isNotEmpty())
    @php($shapes = ['ws-shape-scallop', 'ws-shape-arch', 'ws-shape-blob'])
    <section class="ws-section ws-categories" aria-labelledby="categories-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'categories', 'eyebrow' => __('Pick your treat'), 'title' => __('Sweet categories'), 'arrows' => $catalog->categories()->count() > 4])
            <div class="ws-track" x-ref="track">
                @foreach ($catalog->categories() as $i => $category)
                    <a href="{{ route('tenant.site.menu') }}#cat-{{ $category->id }}" class="ws-scoop-cat group grid justify-items-center gap-4 rounded-[var(--ws-radius)] p-6 text-center">
                        @include('website.partials.img', ['src' => $category->photoUrl(), 'alt' => '', 'class' => $shapes[$i % 3].' aspect-square w-36 object-cover transition group-hover:scale-105', 'w' => 288, 'h' => 288])
                        <span class="ws-h text-xl font-bold">{{ $category->name }}</span>
                        <span class="text-sm opacity-75">{{ trans_choice(':n treat|:n treats', $catalog->inCategory($category->id, 99)->count(), ['n' => $catalog->inCategory($category->id, 99)->count()]) }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
