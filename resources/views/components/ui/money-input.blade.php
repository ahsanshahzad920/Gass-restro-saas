@props(['label', 'name', 'money', 'value' => null])
{{-- The currency comes from the restaurant, never from the template. --}}
<x-ui.input :label="$label" :name="$name" :value="$value" :prefix="$money->currency" inputmode="decimal" dir="ltr" autocomplete="off" {{ $attributes }} />
