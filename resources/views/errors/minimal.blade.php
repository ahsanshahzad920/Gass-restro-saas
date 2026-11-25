<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>@yield('title')</title>
    <style>body{margin:0;min-height:100vh;display:grid;place-content:center;padding:1.5rem;text-align:center;background:#f5f8f3;color:#13251c;font-family:ui-sans-serif,system-ui,sans-serif}b{display:block;font-size:4rem;line-height:1;color:#1a5a3e}p{font-size:1.15rem;max-width:32rem}</style>
</head>
<body><main><b>@yield('code')</b><p>@yield('message')</p></main></body>
</html>
