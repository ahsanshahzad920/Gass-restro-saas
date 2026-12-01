@php($quotes = \App\Models\SiteBlock::query()->shown('testimonial')->with('media')->limit(8)->get())
@php($rating = (float) $website->setting('google_rating', $site))
@if ($quotes->isNotEmpty())
    <section class="hx-section ws-reveal" aria-labelledby="testimonials-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="hx-container">
            @include('theme-heritage::partials.title', ['id' => 'testimonials-title', 'kicker' => __('Reviews'), 'text' => $website->heading('testimonials', __('What Our Customers Say'), 'heading', $site)])
        </div>
        <div class="ws-track hx-quote-track" x-ref="track" tabindex="0" aria-label="{{ __('Reviews, scroll sideways') }}">
            @foreach ($quotes as $i => $quote)
                @php($stars = (int) ($quote->meta['rating'] ?? 5))
                <figure class="hx-quote">
                    <p class="flex justify-center text-[#F59E0B]" aria-label="{{ __('Rated :n out of 5', ['n' => $stars]) }}">@for ($s = 1; $s <= 5; $s++)<x-ui.icon name="star" @class(['size-5', 'fill-current' => $s <= $stars, 'opacity-30' => $s > $stars]) />@endfor</p>
                    <blockquote>“{{ $quote->body }}”</blockquote>
                    <figcaption class="hx-quote-foot">
                        <span class="flex items-center gap-3">
                            @if ($photo = $quote->image())
                                <img src="{{ $photo }}" alt="" class="size-12 rounded-full object-cover" width="48" height="48" loading="lazy">
                            @else
                                <span class="hx-initials" style="--h: {{ ($i * 47) % 360 }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($quote->title, 0, 1)) }}</span>
                            @endif
                            <span><strong class="block text-[var(--hx-heading)]">{{ $quote->title }}</strong>@if ($quote->subtitle)<span class="text-sm">{{ $quote->subtitle }}</span>@endif</span>
                        </span>
                        @if ($rating > 0)<span class="text-xs">{{ __(':n on Google', ['n' => number_format($rating, 1)]) }}</span>@endif
                    </figcaption>
                </figure>
            @endforeach
        </div>
        @include('theme-heritage::partials.dots', ['count' => $quotes->count()])
    </section>
@endif
