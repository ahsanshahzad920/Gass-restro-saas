{{-- Featured Food Categories: plate in a flower frame, name and dish count; click → menu filtered by category. --}}
@php($cats = $catalog->categories()->filter(fn ($c) => $c->photoUrl() || $catalog->inCategory($c->id, 1)->first()?->photoUrl())->values())
@if ($cats->isNotEmpty())
    <section class="hx-section ws-reveal" aria-labelledby="categories-title">
        <div class="hx-container">
            @include('theme-heritage::partials.title', ['id' => 'categories-title', 'kicker' => __('Menu'), 'text' => $website->heading('categories', __('Featured Food Categories'), 'heading', $site)])
            <div class="hx-cat-strip" tabindex="0" aria-label="{{ __('Categories, scroll sideways') }}">
                @foreach ($cats as $category)
                    @php($n = $catalog->inCategory($category->id, 999)->count())
                    <a href="{{ route('tenant.site.menu', ['cat' => $category->id]) }}" class="hx-cat">
                        <span class="hx-flower">@include('website.partials.img', ['src' => $category->photoUrl() ?? $catalog->inCategory($category->id, 1)->first()?->photoUrl(), 'alt' => '', 'class' => 'hx-cat-img', 'w' => 256, 'h' => 256])</span>
                        <span class="hx-cat-name">{{ $category->name }}</span>
                        <span class="hx-cat-count">{{ trans_choice(':n dish|:n dishes', $n, ['n' => $n]) }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
