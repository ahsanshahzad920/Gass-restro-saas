@props(['label', 'value', 'max' => 100, 'text' => null])
<div {{ $attributes }}>
    <div class="mb-1.5 flex justify-between gap-3"><span class="font-semibold">{{ $label }}</span><span class="tabular-nums text-ink-soft">{{ $text ?? "$value / $max" }}</span></div>
    <span class="meter" role="meter" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="{{ $max }}" aria-valuenow="{{ $value }}"><span style="width: {{ min(100, $value / $max * 100) }}%"></span></span>
</div>
