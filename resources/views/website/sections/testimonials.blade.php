@php($quotes = \App\Models\SiteBlock::query()->shown('testimonial')->with('media')->limit(12)->get())
@if ($quotes->isNotEmpty())
    <section class="ws-section ws-testimonials" aria-labelledby="testimonials-title" x-data="wsSlider({ auto: 8000 })" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'testimonials', 'eyebrow' => __('Testimonials'), 'title' => __('What our guests say'), 'arrows' => $quotes->count() > 1])
            <div class="ws-track ws-track-3" x-ref="track">
                @foreach ($quotes as $quote)
                    <figure class="ws-card flex h-full flex-col gap-4 p-6">
                        <x-ui.icon name="quote" class="size-8 text-[var(--ws-primary)]" />
                        @if ($rating = (int) ($quote->meta['rating'] ?? 0))
                            <p class="flex" aria-label="{{ __('Rated :n out of 5', ['n' => $rating]) }}">@for ($i = 1; $i <= 5; $i++)<x-ui.icon name="star" @class(['size-4', 'fill-current text-[#e0a526]' => $i <= $rating, 'opacity-30' => $i > $rating]) />@endfor</p>
                        @endif
                        <blockquote class="flex-1 text-lg">{{ $quote->body }}</blockquote>
                        <figcaption class="flex items-center gap-3">
                            @include('website.partials.img', ['src' => $quote->image(), 'alt' => '', 'class' => 'size-12 rounded-full object-cover', 'w' => 96, 'h' => 96])
                            <span><strong class="block">{{ $quote->title }}</strong>@if ($quote->subtitle)<span class="text-sm opacity-75">{{ $quote->subtitle }}</span>@endif</span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </div>
    </section>
@endif
