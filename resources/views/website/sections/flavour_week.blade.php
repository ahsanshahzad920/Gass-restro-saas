@php($item = $catalog->find((int) $website->setting('flavour_item_id', $site)) ?? $catalog->featured(8)->first(fn ($i) => $i->addonGroups->isEmpty()) ?? $catalog->featured(1)->first())
@if ($item)
    <section class="ws-section ws-flavour ws-reveal" aria-labelledby="flavour_week-title">
        <div class="ws-container">
            <div class="ws-flavour-card ws-tilt">
                @include('website.partials.img', ['src' => $item->photoUrl(), 'alt' => $item->name, 'class' => 'ws-flavour-img', 'w' => 720, 'h' => 720])
                <div>
                    <p class="ws-pill-label">{{ $website->setting('flavour_label', $site) ?? __('Only till Sunday') }}</p>
                    <p class="ws-eyebrow mt-4">{{ $website->heading('flavour_week', __('Flavour of the week'), 'subheading', $site) }}</p>
                    <h2 id="flavour_week-title" class="ws-title mt-1">{{ $item->name }}</h2>
                    @if ($item->description)<p class="mt-3 max-w-md opacity-85">{{ $item->description }}</p>@endif
                    <div class="mt-6 flex flex-wrap items-center gap-4"><p class="ws-price text-2xl"><span>{{ $catalog->price($item->price_minor) }}</span></p>@include('website.partials.add-form', ['class' => 'ws-btn ws-btn-solid'])</div>
                </div>
            </div>
        </div>
    </section>
@endif
