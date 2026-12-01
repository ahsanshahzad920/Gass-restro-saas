{{-- Default theme layout: top bar, header, page, footer. A theme overrides it with layouts/app.blade.php. --}}
@extends('website.layouts.base')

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
