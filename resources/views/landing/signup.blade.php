<x-landing.layout :title="__('Start your free trial')" :settings="app(\App\Support\Settings\PlatformSettings::class)">
    <section class="lp-grain py-10 sm:py-14">
        <div class="lp-container">
            <livewire:signup />
        </div>
    </section>
</x-landing.layout>
