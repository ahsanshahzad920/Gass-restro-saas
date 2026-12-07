{{-- Fast Food: promo strip, order-first header, dark punchy page. --}}
@extends('website.layouts.base')

@section('body_class', 'ws-fastfood')

@section('body')
    @if ($website->shows($theme, 'promo_strip', $site))
        @include($theme->view('sections.promo_strip'))
    @endif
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
