{{-- Shown by website.js only on a device that ordered before (pages stay cacheable). --}}
<section class="ws-reorder" data-reorder hidden aria-label="{{ __('Order again') }}">
    <div class="ws-container flex flex-wrap items-center justify-between gap-3 py-4">
        <p class="ws-h text-xl font-bold">{{ __('Welcome back! Order your usual again?') }}</p>
        <form method="post" action="{{ route('tenant.site.cart.reorder') }}" data-reorder-form><button class="ws-btn ws-btn-solid">{{ __('Add my usual') }}</button></form>
    </div>
</section>
