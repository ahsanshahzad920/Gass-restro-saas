{{-- Spice & Heritage (orange + white): top bar, sticky white header, page, illustrated footer. --}}
@extends('website.layouts.base')

@section('body_class', 'ws-heritage')

@section('body')
    @if ($website->shows($theme, 'top_bar', $site))
        @include($theme->view('sections.top_bar'))
    @endif
    @include($theme->view('sections.header'))
    <main id="main" tabindex="-1" class="outline-none">
        @hasSection('content')
            @yield('content')
        @else
            <div class="hx-container hx-section">{{ $slot ?? '' }}</div>
        @endif
    </main>
    @include($theme->view('sections.footer'))
@endsection
