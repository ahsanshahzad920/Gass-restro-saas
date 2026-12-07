{{-- Error and maintenance pages (403/404/419/500/503) in the "Soft Coral" style: icon, clear message, one main action. --}}
@php
    $code = trim($__env->yieldContent('code'));
    $user = rescue(fn () => auth()->user(), null, false);
    $impersonating = rescue(fn () => app(\App\Support\Tenancy\Impersonation::class)->active(), false, false);
    $home = $user === null ? url('/') : (rescue(fn () => $user->platformRole(), null, false) !== null ? url('admin') : rescue(fn () => route('dashboard'), url('/'), false));
    $icon = match ($code) {
        '403' => '<path d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4z"/><path d="M9.5 12.5l5-5M9.5 7.5l5 5"/>',
        '404' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/><path d="M8.5 11h5"/>',
        '419' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        '503' => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.6 2.6-2.4-.6-.6-2.4z"/>',
        default => '<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
    };
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="theme-color" content="#fbede8">
    <title>@yield('title')</title>
    <style>
        body{margin:0;min-height:100vh;display:grid;place-content:center;padding:1.5rem;text-align:center;background:linear-gradient(135deg,#fbede8 0%,#f8f1ee 45%,#f6f4f2 100%);color:#4a4340;font-family:'Plus Jakarta Sans',ui-sans-serif,system-ui,sans-serif}
        main{max-width:30rem;padding:2rem;border:1px solid #f2e3dd;border-radius:18px;background:rgba(255,255,255,.85);box-shadow:0 1px 2px rgba(120,60,40,.04),0 8px 24px rgba(120,60,40,.06)}
        .icon{display:inline-grid;place-items:center;width:56px;height:56px;border-radius:16px;background:#fde4db;color:#b23f21}
        .code{margin:.9rem 0 0;font-size:13px;font-weight:600;letter-spacing:.06em;color:#746b66}
        h1{margin:.25rem 0 0;font-size:22px;font-weight:700;color:#1f1a17}
        .actions{display:flex;flex-wrap:wrap;justify-content:center;gap:.5rem;margin-top:1.5rem}
        .btn{display:inline-flex;align-items:center;min-height:40px;padding:0 1rem;border-radius:10px;font-family:inherit;font-size:14px;font-weight:600;line-height:1;text-decoration:none;cursor:pointer;border:0}
        .btn-primary{background:#b23f21;color:#fff}.btn-primary:hover{background:#8e331c}
        .btn-secondary{background:#fff;color:#4a4340;box-shadow:inset 0 0 0 1px #eadbd4}.btn-secondary:hover{background:#fdf1ec}
        .btn:focus-visible{outline:3px solid rgba(232,96,60,.5);outline-offset:2px}
        @media (prefers-color-scheme:dark){body{background:#1a1412;color:#e2d6d0}main{background:#241c19;border-color:#3a2d28}h1{color:#f6eeea}.code{color:#b9aaa3}.icon{background:#3d2418;color:#f6a58c}.btn-secondary{background:#241c19;color:#e2d6d0;box-shadow:inset 0 0 0 1px #4a3a33}}
    </style>
</head>
<body>
<main>
    <span class="icon" aria-hidden="true"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">{!! $icon !!}</svg></span>
    <p class="code">{{ __('Error') }} {{ $code }}</p>
    <h1>@yield('message')</h1>
    @hasSection('detail')<p>@yield('detail')</p>@endif
    <div class="actions">
        @yield('action')
        @if ($impersonating)
            <form method="POST" action="{{ route('platform.impersonate.stop') }}">@csrf<button type="submit" class="btn btn-primary">{{ __('Return to admin') }}</button></form>
        @elseif ($code !== '503')
            <a href="{{ $home }}" class="btn btn-primary">{{ $user ? __('Go to dashboard') : __('Go to home page') }}</a>
        @endif
        @if ($code !== '503')<button type="button" class="btn btn-secondary" onclick="history.length > 1 ? history.back() : location.assign('{{ $home }}')">{{ __('Go back') }}</button>@else<button type="button" class="btn btn-primary" onclick="location.reload()">{{ __('Try again') }}</button>@endif
    </div>
</main>
</body>
</html>
