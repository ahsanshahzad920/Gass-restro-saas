{{-- Bite: dark top bar, bold header, near-black hero, light content, dark footer with hours and newsletter. --}}
@extends('website.layouts.base')

@section('body_class', 'ws-bite')

@section('body')
    @if ($website->shows($theme, 'top_bar', $site))
        @include($theme->view('sections.top_bar'))
    @endif
    @include($theme->view('sections.header'))
    @if (session('called'))
        <p class="ws-container mt-4 rounded-lg bg-[var(--color-primary-soft)] p-4 text-[var(--color-on-primary-soft)]" role="status">{{ session('called') }}</p>
    @endif
    <main id="main" tabindex="-1" class="outline-none">
        @hasSection('content')
            @yield('content')
        @else
            <div class="ws-container ws-section">{{ $slot ?? '' }}</div>
        @endif
    </main>
    @include($theme->view('sections.footer'))
@endsection
