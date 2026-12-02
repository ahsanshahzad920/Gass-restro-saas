<x-landing.layout :title="__('Back soon')" :settings="$settings">
    <section class="lp-section">
        <div class="lp-container max-w-xl text-center">
            <h1 class="text-4xl font-extrabold">{{ __('We will be right back') }}</h1>
            <p class="lp-lead mt-4">{{ $message ?: __('We are doing some maintenance. Please try again shortly.') }}</p>
        </div>
    </section>
</x-landing.layout>
