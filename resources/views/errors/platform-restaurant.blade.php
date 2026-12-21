{{-- Self-contained so it renders inside the exception handler, where the framework's
     `errors::` view namespace is not always registered (that caused a 500:
     "No hint path defined for [errors]"). Shown to a platform admin who opened a
     restaurant's back office without a membership there. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Platform admin') }} · {{ config('app.name') }}</title>
    <style>
        :root { color-scheme: light dark; }
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: grid; place-items: center;
            padding: 24px; background: #f9fafb; color: #111827;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
        }
        @media (prefers-color-scheme: dark) { body { background: #0b0f14; color: #e5e7eb; } .muted { color: #9ca3af !important; } .card { background: #111827; } }
        .card { max-width: 32rem; width: 100%; text-align: center; }
        h1 { font-size: 1.5rem; font-weight: 700; margin: 0 0 .5rem; }
        .muted { color: #6b7280; margin: 0 0 1.5rem; line-height: 1.5; }
        .btn {
            display: inline-flex; align-items: center; gap: .5rem; padding: .7rem 1.25rem;
            border-radius: .6rem; background: #0f8a52; color: #fff; font-weight: 600; text-decoration: none;
        }
        .btn:hover { background: #0a6a3e; }
        .back { display: inline-block; margin-top: 1rem; color: #6b7280; text-decoration: underline; }
    </style>
</head>
<body>
    <div class="card">
        <h1>{{ __('You are signed in as platform admin') }}</h1>
        <p class="muted">
            {{ __('The back office for :name belongs to its owner. To see it, view the restaurant as its owner — everything you do is logged under your name.', ['name' => $tenant->name]) }}
        </p>
        <a href="{{ $impersonateUrl }}" class="btn">
            {{ __('View :name as its owner', ['name' => $tenant->name]) }}
        </a>
        <p>
            <a href="{{ url('/admin') }}" class="back">{{ __('Back to the platform dashboard') }}</a>
        </p>
    </div>
</body>
</html>
