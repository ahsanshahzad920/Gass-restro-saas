{{-- Masala: accent top bar, white header with bell and Reservation pill, warm cream page, dark brown footer. --}}
@extends('website.layouts.base')

@section('body_class', 'ws-masala')

@section('body')
    @if ($website->shows($theme, 'top_bar', $site))
        @include($theme->view('sections.top_bar'))
    @endif
    @include($theme->view('sections.header'))
    <main id="main" tabindex="-1" class="outline-none">
        @hasSection('content')
            @yield('content')
        @else
            <div class="ws-container ws-section">{{ $slot ?? '' }}</div>
        @endif
    </main>
    @include($theme->view('sections.footer'))
@endsection
