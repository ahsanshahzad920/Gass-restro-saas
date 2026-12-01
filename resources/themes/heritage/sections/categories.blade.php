{{-- Featured Food Categories: dish photos in scalloped flower frames; click → menu filtered by category. --}}
@php($cats = $catalog->categories()->filter(fn ($c) => $c->photoUrl() || $catalog->inCategory($c->id, 1)->first()?->photoUrl())->values())
@if ($cats->isNotEmpty())
    <section class="hx-section ws-reveal" aria-labelledby="categories-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="hx-container">
            <h2 id="categories-title" class="hx-h2 text-center">{{ $website->heading('categories', __('Featured Food Categories'), 'heading', $site) }}</h2>
            <div class="ws-track hx-cat-track mt-12" x-ref="track" tabindex="0" aria-label="{{ __('Categories, scroll sideways') }}">
                @foreach ($cats as $category)
                    <a href="{{ route('tenant.site.menu', ['cat' => $category->id]) }}" class="hx-cat">
                        <span class="hx-flower">@include('website.partials.img', ['src' => $category->photoUrl() ?? $catalog->inCategory($category->id, 1)->first()?->photoUrl(), 'alt' => '', 'class' => 'hx-cat-img', 'w' => 240, 'h' => 240])</span>
                        <span class="hx-cat-name">{{ $category->name }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
