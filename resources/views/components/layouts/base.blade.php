@props(['title' => null, 'brand' => config('app.name')])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar', 'ur'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0f3325">
    <title>{{ $title ? $title.' | '.$brand : $brand }}</title>
    {{ $head ?? '' }}
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- After the stylesheet, so a restaurant's tokens win. Generated and safe to print. --}}
    {{ $theme ?? '' }}
</head>
<body class="min-h-dvh antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 button button-primary">{{ __('Skip to content') }}</a>
    {{ $slot }}
</body>
</html>
