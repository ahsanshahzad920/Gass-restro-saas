<section class="ws-page-header">
    <div class="ws-container py-12 md:py-16">
        <nav aria-label="{{ __('Breadcrumb') }}" class="text-sm opacity-75"><ol class="flex flex-wrap gap-2"><li><a href="{{ route('tenant.home') }}" class="hover:underline">{{ __('Home') }}</a></li><li aria-hidden="true">/</li><li aria-current="page">{{ $title }}</li></ol></nav>
        <h1 class="ws-title mt-3 text-4xl sm:text-5xl">{{ $title }}</h1>
        @if ($lead ?? null)<p class="mt-3 max-w-2xl text-lg opacity-85">{{ $lead }}</p>@endif
    </div>
</section>
