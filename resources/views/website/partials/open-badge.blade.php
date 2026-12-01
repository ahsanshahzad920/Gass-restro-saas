@php($hours = \App\Support\Website\Hours::state($catalog->branch()))
@if ($hours['label'] !== '')
    <span @class(['ws-open', 'is-open' => $hours['open'], 'is-closed' => ! $hours['open'], $class ?? '']) role="status"><span class="ws-open-dot" aria-hidden="true"></span>{{ $hours['label'] }}</span>
@endif
