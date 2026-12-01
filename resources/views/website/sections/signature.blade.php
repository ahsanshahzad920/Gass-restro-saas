@if (($items = $catalog->featured(6))->isNotEmpty())
    <section class="ws-section ws-signature ws-reveal" aria-labelledby="signature-title">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'signature', 'eyebrow' => __('From our kitchen'), 'title' => __('Signature dishes')])
            <div class="ws-hscroll" tabindex="0" aria-label="{{ __('Signature dishes, scroll sideways') }}">
                @foreach ($items as $item)
                    <div class="ws-tilt">@include('website.partials.item', ['item' => $item, 'layout' => 'big'])</div>
                @endforeach
            </div>
        </div>
    </section>
@endif
