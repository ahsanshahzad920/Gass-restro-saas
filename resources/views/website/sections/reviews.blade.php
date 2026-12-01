@php($quotes = \App\Models\SiteBlock::query()->shown('testimonial')->with('media')->limit(6)->get())
@php($rating = (float) $website->setting('google_rating', $site))
@if ($quotes->isNotEmpty() || $rating > 0)
    <section class="ws-section ws-reviews ws-reveal" aria-labelledby="reviews-title" x-data="wsSlider({ auto: 8000 })" @keydown="keys($event)">
        <div class="ws-container grid gap-8 lg:grid-cols-[18rem_1fr]">
            <div>
                <p class="ws-eyebrow">{{ $website->heading('reviews', __('Reviews'), 'subheading', $site) }}</p>
                <h2 id="reviews-title" class="ws-title mt-1">{{ $website->heading('reviews', __('Loved by our guests'), 'heading', $site) }}</h2>
                @if ($rating > 0)
                    <p class="ws-rating mt-6"><strong>{{ number_format($rating, 1) }}</strong>
                        <span class="flex" aria-label="{{ __('Rated :n out of 5 on Google', ['n' => number_format($rating, 1)]) }}">@for ($i = 1; $i <= 5; $i++)<x-ui.icon name="star" @class(['size-5', 'fill-current' => $i <= round($rating), 'opacity-30' => $i > round($rating)]) />@endfor</span>
                        <span class="text-sm opacity-80">{{ $website->setting('google_reviews', $site) ? __(':n Google reviews', ['n' => $website->setting('google_reviews', $site)]) : __('on Google') }}</span></p>
                    @if ($url = $website->setting('google_url', $site))<a href="{{ $url }}" target="_blank" rel="noopener" class="mt-3 inline-block underline">{{ __('Read all reviews') }}</a>@endif
                @endif
                @if ($quotes->count() > 1)
                    <div class="mt-6 flex gap-2"><button type="button" class="ws-arrow" @click="prev()" aria-label="{{ __('Previous') }}"><x-ui.icon name="chevron-left" class="size-5" /></button><button type="button" class="ws-arrow" @click="next()" aria-label="{{ __('Next') }}"><x-ui.icon name="chevron-right" class="size-5" /></button></div>
                @endif
            </div>
            <div class="ws-track ws-track-3 min-w-0" x-ref="track">
                @foreach ($quotes as $quote)
                    <figure class="ws-card ws-review flex h-full flex-col gap-3 p-6">
                        <p class="flex" aria-label="{{ __('Rated :n out of 5', ['n' => (int) ($quote->meta['rating'] ?? 5)]) }}">@for ($i = 1; $i <= 5; $i++)<x-ui.icon name="star" @class(['size-4', 'fill-current text-[#e0a526]' => $i <= (int) ($quote->meta['rating'] ?? 5), 'opacity-30' => $i > (int) ($quote->meta['rating'] ?? 5)]) />@endfor</p>
                        <blockquote class="flex-1 text-lg">“{{ $quote->body }}”</blockquote>
                        <figcaption><strong>{{ $quote->title }}</strong>@if ($quote->subtitle) <span class="opacity-70">· {{ $quote->subtitle }}</span>@endif</figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
@endif
