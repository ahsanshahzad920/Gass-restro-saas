@extends($theme->view('layouts.app'))

@section('content')
    <section class="ws-container ws-section grid justify-items-center gap-5 text-center">
        <svg viewBox="0 0 200 120" class="w-56" aria-hidden="true"><ellipse cx="100" cy="92" rx="88" ry="18" fill="var(--color-sunken)" /><circle cx="100" cy="64" r="46" fill="var(--color-card, #fff)" stroke="var(--ws-primary)" stroke-width="6" /><path d="M84 56h32M84 70h20" stroke="var(--ws-primary)" stroke-width="6" stroke-linecap="round" /></svg>
        <h1 class="ws-title">{{ __('Something went wrong in our kitchen') }}</h1>
        <p class="max-w-md opacity-80">{{ __('Please try again in a moment. If it keeps happening, call us and we will take your order.') }}</p>
        <div class="flex flex-wrap justify-center gap-3"><a href="{{ route('tenant.site.menu') }}" class="ws-btn ws-btn-solid">{{ __('Back to menu') }}</a><button type="button" class="ws-btn ws-btn-outline" onclick="location.reload()">{{ __('Try again') }}</button></div>
    </section>
@endsection
