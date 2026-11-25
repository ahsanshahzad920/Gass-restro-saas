<x-layouts.panel :title="$tenant->name">
    <section class="panel p-6 border-danger">
        <x-status :status="$tenant->status" />
        <h1 class="mt-4 text-3xl font-extrabold">{{ __(':restaurant is paused', ['restaurant' => $tenant->name]) }}</h1>
        @if ($tenant->suspension_reason)<p class="mt-3 max-w-prose">{{ $tenant->suspension_reason }}</p>@endif
        <p class="mt-3 max-w-prose text-ink-soft">{{ __('Your website and dashboard are not available. Your data is safe.') }}</p>
        @if (config('dinein.support_email'))<a class="btn btn-primary mt-5" href="mailto:{{ config('dinein.support_email') }}">{{ __('Contact support') }}</a>@endif
    </section>
</x-layouts.panel>
