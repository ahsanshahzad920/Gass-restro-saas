@extends($theme->view('layouts.app'))

@section('content')
    <section class="ws-container ws-section grid justify-items-center gap-5 text-center">
        <svg viewBox="0 0 200 120" class="w-56" aria-hidden="true"><ellipse cx="100" cy="92" rx="88" ry="18" fill="var(--color-sunken)" /><circle cx="100" cy="64" r="46" fill="var(--color-card, #fff)" stroke="var(--ws-primary)" stroke-width="6" /><text x="100" y="78" text-anchor="middle" font-size="36" font-weight="700" fill="var(--ws-primary)">404</text></svg>
        <h1 class="ws-title">{{ __('This plate is empty') }}</h1>
        <p class="max-w-md opacity-80">{{ __('We could not find that page. It may have moved, or the link may be old.') }}</p>
        <div class="flex flex-wrap justify-center gap-3"><a href="{{ route('tenant.home') }}" class="ws-btn ws-btn-solid">{{ __('Back home') }}</a><a href="{{ route('tenant.site.menu') }}" class="ws-btn ws-btn-outline">{{ __('See the menu') }}</a></div>
    </section>
@endsection
