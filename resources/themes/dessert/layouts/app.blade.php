{{-- Dessert & Ice Cream: glass header, pastel bands, soft coloured shadows. --}}
@extends('website.layouts.base')

@section('body_class', 'ws-dessert')

@section('body')
    @include($theme->view('sections.header'))
    <main id="main" tabindex="-1" class="outline-none">
        @hasSection('content')
            @yield('content')
        @else
            <div class="ws-container ws-section pt-28">{{ $slot ?? '' }}</div>
        @endif
    </main>
    @include($theme->view('sections.footer'))
@endsection
