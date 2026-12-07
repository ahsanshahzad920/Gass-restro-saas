{{-- Dessert & Ice Cream: glass header, pastel bands, soft coloured shadows. --}}
@extends('website.layouts.base')

@section('body_class', 'ws-dessert')

@section('body')
    @include('website.partials.site-header')
    <main id="main" tabindex="-1" class="outline-none">
        @hasSection('content')
            @yield('content')
        @else
            <div class="ws-container ws-section">{{ $slot ?? '' }}</div>
        @endif
    </main>
    @include('website.partials.site-footer')
@endsection
