@if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))
    <section class="ws-section ws-reserve" aria-labelledby="reservation_map-title" id="book">
        <div class="ws-container grid gap-8 lg:grid-cols-2">
            <div class="ws-card p-6 sm:p-8">
                <p class="ws-eyebrow">{{ $website->heading('reservation_map', __('Reservation'), 'subheading', $site) }}</p>
                <h2 id="reservation_map-title" class="ws-title mt-1">{{ $website->heading('reservation_map', __('Book a table'), 'heading', $site) }}</h2>
                @include('website.partials.reservation-form')
            </div>
            @include('website.partials.map', ['class' => 'min-h-80 h-full w-full rounded-[var(--ws-radius)]'])
        </div>
    </section>
@endif
