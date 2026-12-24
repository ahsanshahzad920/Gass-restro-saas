@props([
    'order' => null,
    'state' => null,
    'amount' => null,
    'dark' => false,
])
{{--
    One shared payment tag, used everywhere a payment state is shown (POS list + panel, Tables, KDS,
    /orders, Hub). Colours are inline hex so they look identical regardless of which panel's CSS is
    loaded. Never colour alone — always an icon + text.
--}}
@php
    $state = $state ?? $order?->paymentState() ?? 'unpaid';
    $due = $amount ?? $order?->balanceDue() ?? 0;
    $fmt = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m);

    // [background, text, icon, label]
    [$bg, $fg, $icon, $label] = match ($state) {
        'paid' => ['#15803d', '#ffffff', 'check', __('Paid')],
        'part_paid' => ['#fef3c7', '#92400e', 'coins', __('Part-paid · :x due', ['x' => $fmt($due)])],
        'unpaid' => ['#fee2e2', '#991b1b', 'circle-alert', $due > 0 ? __('Unpaid · :x', ['x' => $fmt($due)]) : __('Unpaid')],
        'part_refunded' => ['#e5e7eb', '#374151', 'undo-2', __('Part-refunded')],
        'refunded' => ['#e5e7eb', '#374151', 'undo-2', __('Refunded')],
        'on_account' => ['#dbeafe', '#1e40af', 'clock', __('On account')],
        default => ['#e5e7eb', '#374151', 'banknote', __(ucfirst((string) $state))],
    };
    // The solid-green Paid tag needs a faint border to stay visible on dark backgrounds.
    $border = $dark && $state === 'paid' ? 'border:1px solid rgba(255,255,255,.2);' : '';
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 whitespace-nowrap rounded-full']) }}
    style="background:{{ $bg }};color:{{ $fg }};font-size:12px;font-weight:600;line-height:1;padding:4px 8px;{{ $border }}">
    <x-ui.icon :name="$icon" class="size-3.5 shrink-0" />{{ $label }}
</span>
