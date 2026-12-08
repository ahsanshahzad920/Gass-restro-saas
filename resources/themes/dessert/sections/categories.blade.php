{{-- Featured categories: scalloped round photo (category image, 400×400), name, "N items available" (real counts), slider. --}}
@php($cats = $catalog->categories())
@if ($cats->isNotEmpty())
    <section class="dz-section ws-reveal" aria-labelledby="categories-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            <div class="dz-head-row">
                @include('theme-dessert::partials.title', ['id' => 'categories-title', 'kicker' => $website->heading('categories', __('Sweet picks'), 'subheading', $site), 'text' => $website->heading('categories', __('Featured categories'), 'heading', $site), 'center' => false])
                <div class="dz-arrows"><button type="button" class="dz-arrow" @click="prev()" aria-label="{{ __('Previous') }}"><x-ui.icon name="chevron-left" class="size-5 rtl:rotate-180" /></button><button type="button" class="dz-arrow" @click="next()" aria-label="{{ __('Next') }}"><x-ui.icon name="chevron-right" class="size-5 rtl:rotate-180" /></button></div>
            </div>
            <div class="ws-track dz-cat-track" x-ref="track" tabindex="0" aria-label="{{ __('Categories, scroll sideways') }}">
                @foreach ($cats as $category)
                    @php($n = $catalog->inCategory($category->id, 999)->count())
                    <a href="{{ route('tenant.site.menu', ['cat' => $category->id]) }}" class="dz-cat">
                        <span class="dz-frame"><span class="dz-scallop">@include('website.partials.img', ['src' => $category->photoUrl() ?? $catalog->inCategory($category->id, 1)->first()?->photoUrl(), 'alt' => '', 'class' => 'dz-img', 'w' => 400, 'h' => 400])</span></span>
                        <span class="dz-cat-name">{{ $category->name }}</span>
                        <span class="dz-cat-count">{{ trans_choice(':n item available|:n items available', $n, ['n' => $n]) }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
