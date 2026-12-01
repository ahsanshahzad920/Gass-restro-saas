<section class="ws-section ws-newsletter" aria-labelledby="newsletter-title">
    <div class="ws-container">
        <div class="ws-newsletter-box grid items-center gap-6 rounded-[var(--ws-radius)] p-8 sm:p-12 md:grid-cols-2">
            <div>
                <h2 id="newsletter-title" class="ws-title">{{ $website->heading('newsletter', __('Get our news and offers'), 'heading', $site) }}</h2>
                <p class="mt-2 opacity-85">{{ $website->heading('newsletter', __('New dishes, events and offers. No spam, unsubscribe any time.'), 'subheading', $site) }}</p>
            </div>
            @include('website.partials.newsletter-form')
        </div>
    </div>
</section>
