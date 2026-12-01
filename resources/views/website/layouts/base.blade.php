{{-- The page skeleton every theme extends: head, the theme's body (@section('body')), then the floating helpers. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar', 'ur'], true) ? 'rtl' : 'ltr' }}">
<head>
    @include('website.partials.head')
</head>
<body class="ws ws-theme-{{ $theme->key }} @yield('body_class') min-h-dvh antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 ws-btn ws-btn-solid">{{ __('Skip to content') }}</a>
    @yield('body')
    @include('website.partials.essentials')
    @include('website.partials.end')
</body>
</html>
