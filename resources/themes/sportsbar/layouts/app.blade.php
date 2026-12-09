{{-- Sports Bar & Grill: the top bar, the shared header, the page, then a sticky action bar on phones
     so Order, Call, Directions and Book are always one thumb away. --}}
@extends('website.layouts.base')

@section('body_class', 'ws-sportsbar')

@section('body')
    @if ($website->shows($theme, 'top_bar', $site))
        @include($theme->view('sections.top_bar'))
    @endif
    @include('website.partials.site-header')
    <main id="main" tabindex="-1" class="outline-none">
        @hasSection('content')
            @yield('content')
        @else
            <div class="ws-container ws-slot">{{ $slot ?? '' }}</div>
        @endif
    </main>
    @include('website.partials.site-footer')
    @include('theme-sportsbar::partials.dock')
@endsection
