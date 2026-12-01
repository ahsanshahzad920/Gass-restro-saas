{{-- Scoop: chocolate top bar and header flowing into the chocolate hero, pastel content, chocolate footer. --}}
@extends('website.layouts.base')

@section('body_class', 'ws-scoop')

@section('body')
    <div class="ws-scoop-dark">
        @if ($website->shows($theme, 'top_bar', $site))
            @include($theme->view('sections.top_bar'))
        @endif
        @include($theme->view('sections.header'))
    </div>
    <main id="main" tabindex="-1" class="outline-none">
        @hasSection('content')
            @yield('content')
        @else
            <div class="ws-container ws-section">{{ $slot ?? '' }}</div>
        @endif
    </main>
    @include($theme->view('sections.footer'))
@endsection
