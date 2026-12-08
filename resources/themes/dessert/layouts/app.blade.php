{{-- Dessert & Ice Cream (dark chocolate + caramel): optional top bar, the shared header and footer
     in the theme's skin, doodle backdrop, drip dividers between home sections. --}}
@extends('website.layouts.base')

@section('body_class', 'ws-dessert')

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
    @include('theme-dessert::partials.drip', ['class' => 'dz-drip-footer'])
    @include('website.partials.site-footer')
@endsection
