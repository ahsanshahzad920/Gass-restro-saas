{{-- Featured Food Categories (every category; no photo = its initial): plate in a flower frame, name and dish count; click → menu filtered by category. --}}
@php($cats = $catalog->categories())
@if ($cats->isNotEmpty())
    <section class="hx-section ws-reveal" aria-labelledby="categories-title">
        <div class="hx-container">
            @include('theme-heritage::partials.title', ['id' => 'categories-title', 'kicker' => __('Menu'), 'text' => $website->heading('categories', __('Featured Food Categories'), 'heading', $site)])
            <div class="hx-cat-strip" tabindex="0" aria-label="{{ __('Categories, scroll sideways') }}">
                @foreach ($cats as $category)
                    @php($n = $catalog->inCategory($category->id, 999)->count())
                    <a href="{{ route('tenant.site.menu', ['cat' => $category->id]) }}" class="hx-cat">
                        @php($photo = $category->photoUrl() ?? $catalog->inCategory($category->id, 1)->first(fn ($i) => $i->photoUrl())?->photoUrl())
                        <span class="hx-flower">@if ($photo)@include('website.partials.img', ['src' => $photo, 'alt' => '', 'class' => 'hx-cat-img', 'w' => 256, 'h' => 256])@else<span class="hx-cat-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($category->name, 0, 1)) }}</span>@endif</span>
                        <span class="hx-cat-name">{{ $category->name }}</span>
                        <span class="hx-cat-count">{{ trans_choice(':n dish|:n dishes', $n, ['n' => $n]) }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>
@endif
