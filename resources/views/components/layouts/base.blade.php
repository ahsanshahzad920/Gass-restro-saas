@props(['title' => null, 'fullTitle' => null, 'brand' => config('app.name'), 'dashboard' => false, 'coral' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), ['ar', 'ur'], true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $coral ? '#fbede8' : '#0f3325' }}">
    <link rel="icon" href="{{ asset('brand/icon.svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ asset('brand/icon-180.png') }}">
    <title>{{ $fullTitle ?: ($title ? $title.' | '.$brand : $brand) }}</title>
    {{ $head ?? '' }}
    @if ($dashboard)
        <script>document.documentElement.dataset.themed='';try{var t=localStorage.getItem('theme')}catch(e){}document.documentElement.dataset.theme=t==='dark'||(t!=='light'&&matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light'</script>
    @endif
    @vite(array_merge(['resources/css/app.css', 'resources/js/app.js'], $dashboard ? ['resources/js/dashboard.js'] : []))
    {{-- After the stylesheet, so a restaurant's tokens win. Generated and safe to print. --}}
    {{ $theme ?? '' }}
</head>
<body @class(['min-h-dvh antialiased', 'coral coral-page' => $coral])>
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 btn btn-primary">{{ __('Skip to content') }}</a>
    {{ $slot }}
</body>
</html>
