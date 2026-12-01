@php($tabs = $catalog->categories()->take(5))
@if ($tabs->isNotEmpty())
    <section class="ws-section ws-tabs" aria-labelledby="product_tabs-title" x-data="wsTabs('{{ $tabs->first()->id }}')">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'product_tabs', 'eyebrow' => __('Our menu'), 'title' => __('Something for everyone'), 'center' => true])
            <div role="tablist" aria-label="{{ __('Categories') }}" class="mb-8 flex flex-wrap justify-center gap-2" @keydown="keys($event)">
                @foreach ($tabs as $category)
                    <button type="button" role="tab" id="tab-{{ $category->id }}" aria-controls="panel-{{ $category->id }}" class="ws-tab ws-btn min-h-11 px-5"
                        :class="active === '{{ $category->id }}' ? 'ws-btn-solid' : 'ws-btn-outline'" :aria-selected="active === '{{ $category->id }}'" :tabindex="active === '{{ $category->id }}' ? 0 : -1" @click="select('{{ $category->id }}')">{{ $category->name }}</button>
                @endforeach
            </div>
            @foreach ($tabs as $category)
                <div role="tabpanel" id="panel-{{ $category->id }}" aria-labelledby="tab-{{ $category->id }}" x-show="active === '{{ $category->id }}'" @if (! $loop->first) x-cloak @endif
                    @class(['grid gap-5', ($theme->variants['tabs'] ?? '') === 'list' ? 'md:grid-cols-2' : 'sm:grid-cols-2 lg:grid-cols-4'])>
                    @foreach ($catalog->inCategory($category->id) as $item)
                        @include($theme->view('partials.product'), ['item' => $item, 'layout' => ($theme->variants['tabs'] ?? '') === 'list' ? 'list' : 'card'])
                    @endforeach
                </div>
            @endforeach
        </div>
    </section>
@endif
