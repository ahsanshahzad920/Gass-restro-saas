{{-- Top bar: tonight's hours, tap-to-call and the promo line. Each part disappears on its own, and
     the bar itself is skipped when all three are empty. --}}
@php
    $venue = app(\App\Support\Website\Venue::class);
    $hours = \App\Support\Website\Hours::state($venue->branch());
    $promo = $website->heading('top_bar', '', 'text', $site) ?: ($website->setting('promo_text', $site) ?? '');
    $tel = $venue->tel($site);
@endphp
@if ($hours['label'] !== '' || $tel !== null || $promo !== '')
    <div class="ws-sb-topbar">
        <div class="ws-container flex flex-wrap items-center justify-between gap-x-5 gap-y-1 py-2">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                @if ($hours['label'] !== '')
                    <span class="ws-open {{ $hours['open'] ? 'is-open' : 'is-closed' }}">
                        <span class="ws-open-dot" aria-hidden="true"></span>{{ $hours['label'] }}
                    </span>
                @endif
                @if ($tel)
                    <a href="{{ $tel }}" class="inline-flex items-center gap-1.5 font-semibold text-white hover:underline">
                        <x-ui.icon name="phone" class="size-4" />{{ $venue->phone($site) }}
                    </a>
                @endif
            </div>
            @if ($promo !== '')<p class="font-semibold tracking-wide text-white">{{ $promo }}</p>@endif
        </div>
    </div>
@endif
