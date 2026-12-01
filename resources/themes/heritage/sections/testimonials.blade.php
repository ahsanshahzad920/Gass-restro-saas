@php($quotes = \App\Models\SiteBlock::query()->shown('testimonial')->with('media')->limit(8)->get())
@php($rating = (float) $website->setting('google_rating', $site))
@if ($quotes->isNotEmpty())
    <section class="hx-section ws-reveal" aria-labelledby="testimonials-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="hx-container">
            <h2 id="testimonials-title" class="hx-h2 text-center">{{ $website->heading('testimonials', __('What Our Customers Say'), 'heading', $site) }}</h2>
        </div>
        <div class="ws-track hx-quote-track mt-12" x-ref="track" tabindex="0" aria-label="{{ __('Reviews, scroll sideways') }}">
            @foreach ($quotes as $quote)
                <figure class="hx-quote">
                    <blockquote>“{{ $quote->body }}”</blockquote>
                    <figcaption class="hx-quote-foot">
                        <span class="flex items-center gap-3">
                            @include('website.partials.img', ['src' => $quote->image(), 'alt' => '', 'class' => 'size-12 rounded-full object-cover', 'w' => 96, 'h' => 96])
                            <span><strong class="block text-[var(--hx-heading)]">{{ $quote->title }}</strong>@if ($quote->subtitle)<span class="text-sm">{{ $quote->subtitle }}</span>@endif</span>
                        </span>
                        <span class="text-end">
                            <span class="flex justify-end text-[var(--hx-brand)]" aria-label="{{ __('Rated :n out of 5', ['n' => (int) ($quote->meta['rating'] ?? 5)]) }}">@for ($i = 1; $i <= 5; $i++)<x-ui.icon name="star" @class(['size-4', 'fill-current' => $i <= (int) ($quote->meta['rating'] ?? 5)]) />@endfor</span>
                            @if ($rating > 0)<span class="text-xs">{{ __(':n on Google', ['n' => number_format($rating, 1)]) }}</span>@endif
                        </span>
                    </figcaption>
                </figure>
            @endforeach
        </div>
        @include('theme-heritage::partials.dots', ['count' => $quotes->count()])
    </section>
@endif
