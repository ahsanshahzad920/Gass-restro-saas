{{-- How an announcement looks in a restaurant's dashboard. Inline tone colours so it renders the
     same regardless of which panel's compiled CSS is loaded. --}}
@php
    $tones = [
        'info' => ['#7dd3fc', '#f0f9ff', '#082f49'],
        'warning' => ['#fcd34d', '#fffbeb', '#451a03'],
        'success' => ['#6ee7b7', '#ecfdf5', '#022c22'],
    ];
    [$border, $bg, $text] = $tones[$tone ?? 'info'] ?? $tones['info'];
@endphp
<div class="flex items-start gap-3 rounded-xl border p-4" style="border-color: {{ $border }}; background: {{ $bg }}; color: {{ $text }}">
    <div class="grow">
        <p class="font-semibold">{{ $title ?: __('Announcement title') }}</p>
        <p class="mt-1 whitespace-pre-line text-sm">{{ $body ?: __('Your message to restaurants appears here.') }}</p>
    </div>
    <span class="shrink-0 rounded p-1" style="opacity:.6"><x-ui.icon name="x" class="size-4" /></span>
</div>
