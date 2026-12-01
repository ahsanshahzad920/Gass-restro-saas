@php($lists = $catalog->categories()->take(3))
@if ($lists->isNotEmpty())
    <section class="ws-section ws-price-list" aria-labelledby="price_list-title">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'price_list', 'eyebrow' => __('Price list'), 'title' => __('Flexible prices'), 'center' => true])
            <div class="grid gap-6 md:grid-cols-3">
                @foreach ($lists as $category)
                    <article class="ws-card ws-price-card p-6">
                        <h3 class="ws-h text-2xl font-bold">{{ $category->name }}</h3>
                        <ul class="mt-4 grid gap-3">
                            @foreach ($catalog->inCategory($category->id, 6) as $item)
                                <li class="flex items-baseline gap-2"><a href="{{ $catalog->addUrl($item) }}" class="font-medium hover:underline">{{ $item->name }}</a><span class="flex-1 border-b-2 border-dotted border-current/30" aria-hidden="true"></span><span class="font-bold tabular-nums">{{ $catalog->price($item->price_minor) }}</span></li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
@endif
