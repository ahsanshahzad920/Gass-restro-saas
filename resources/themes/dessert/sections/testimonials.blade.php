{{-- Testimonials slider (Website › Testimonials, visible ones only): photo, name, role/location, stars, quote. --}}
@php($quotes = \App\Models\SiteBlock::query()->shown('testimonial')->with('media')->limit(8)->get())
@if ($quotes->isNotEmpty())
    <section class="dz-section dz-doodle ws-reveal" aria-labelledby="testimonials-title" x-data="wsSlider({ auto: 7000 })" @keydown="keys($event)">
        <div class="ws-container">
            @include('theme-dessert::partials.title', ['id' => 'testimonials-title', 'kicker' => $website->heading('testimonials', __('Testimonials'), 'subheading', $site), 'text' => $website->heading('testimonials', __('What our guests say'), 'heading', $site)])
            <div class="ws-track dz-quote-track" x-ref="track" tabindex="0" aria-label="{{ __('Reviews, scroll sideways') }}">
                @foreach ($quotes as $quote)
                    @php($stars = max(1, min(5, (int) ($quote->meta['rating'] ?? 5))))
                    <figure class="dz-quote">
                        <p class="dz-stars" aria-label="{{ __('Rated :n out of 5', ['n' => $stars]) }}">@for ($s = 1; $s <= 5; $s++)<x-ui.icon name="star" @class(['size-4', 'fill-current' => $s <= $stars, 'opacity-30' => $s > $stars]) />@endfor</p>
                        <blockquote>“{{ $quote->body }}”</blockquote>
                        <figcaption>
                            @if ($photo = $quote->image())<img src="{{ $photo }}" alt="{{ $quote->title }}" width="56" height="56" loading="lazy">@else<span class="dz-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr($quote->title, 0, 1)) }}</span>@endif
                            <span><strong>{{ $quote->title }}</strong>@if ($quote->subtitle)<span>{{ $quote->subtitle }}</span>@endif</span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
            @include('theme-dessert::partials.dots', ['count' => $quotes->count()])
        </div>
    </section>
@endif
