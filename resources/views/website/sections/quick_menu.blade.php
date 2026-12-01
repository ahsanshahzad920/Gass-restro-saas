{{-- Order-first menu: sticky category tabs with scroll-spy, compact rows, "+" adds at once. --}}
@php($cats = $catalog->categories())
@if ($cats->isNotEmpty())
    <section class="ws-section ws-quick" aria-labelledby="quick_menu-title" id="menu">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'quick_menu', 'eyebrow' => __('Order in seconds'), 'title' => __('Menu')])
            @include('website.partials.order-mode')
            <nav class="ws-quick-tabs" aria-label="{{ __('Menu categories') }}" data-spy>
                @foreach ($cats as $c)<a href="#qcat-{{ $c->id }}" class="ws-quick-tab">{{ $c->name }}</a>@endforeach
            </nav>
            @foreach ($cats as $c)
                <div id="qcat-{{ $c->id }}" class="ws-quick-group" data-spy-target>
                    <h3 class="ws-h mb-3 mt-8 text-3xl">{{ $c->name }}</h3>
                    <div class="grid gap-3 md:grid-cols-2">@foreach ($catalog->inCategory($c->id, 40) as $item)@include('website.partials.item', ['item' => $item, 'layout' => 'row'])@endforeach</div>
                </div>
            @endforeach
        </div>
    </section>
@endif
