@props(['title', 'page'])
@php
    $pages = ['foundations' => __('Foundations'), 'components' => __('Components'), 'menu' => __('Menu and branding'), 'orders' => __('Orders and shell'), 'charts' => __('Charts')];
    $go = collect($pages)->map(fn ($text, $key) => [$text, route('styleguide', $key), 'book-open', 'styleguide '.$key])->values()->all();
@endphp
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} | {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('brand/icon.svg') }}" type="image/svg+xml">
    <script>document.documentElement.dataset.themed='';try{var t=localStorage.getItem('theme')}catch(e){}document.documentElement.dataset.theme=t==='dark'||(t!=='light'&&matchMedia('(prefers-color-scheme: dark)').matches)?'dark':'light'</script>
    @vite(['resources/css/styleguide.css', 'resources/js/styleguide.js'])
</head>
<body class="antialiased">
    <header class="sticky top-0 z-30 border-b border-line bg-paper">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-3 sm:px-8">
            <a href="{{ route('styleguide') }}" class="rounded-lg"><x-brand /></a>
            <div class="flex max-w-full flex-wrap gap-3"><x-ui.theme-switch />
                <div class="switcher" role="group" aria-label="Direction"><button type="button" data-dir-set="ltr" aria-pressed="true">LTR</button><button type="button" data-dir-set="rtl" aria-pressed="false">RTL</button></div></div>
        </div>
        <nav aria-label="Styleguide" class="scroll mx-auto flex max-w-6xl gap-1 px-4 pb-2 sm:px-8">
            @foreach ($pages as $key => $text)<a href="{{ route('styleguide', $key) }}" @if ($key === $page) aria-current="page" @endif class="whitespace-nowrap rounded-control px-3 py-2 font-semibold {{ $key === $page ? 'bg-primary-soft text-on-primary-soft' : 'text-ink-soft hover:bg-sunken' }}">{{ $text }}</a>@endforeach
        </nav>
    </header>
    <main id="main" class="mx-auto max-w-6xl px-4 py-12 sm:px-8">
        <h1 class="mb-12 text-4xl font-extrabold sm:text-5xl">{{ $title }}</h1>
        {{ $slot }}
    </main>
    <x-ui.palette :groups="['Styleguide' => $go, 'Orders' => [['Open orders', route('styleguide', 'orders'), 'bell-ring', 'live board kitchen'], ['Print the last receipt', route('styleguide', 'orders'), 'printer', 'ticket']], 'Menu' => [['Add a dish', route('styleguide', 'menu'), 'plus', 'item new'], ['Table QR codes', route('styleguide', 'menu'), 'qr-code', 'print']]]" />
</body>
</html>
