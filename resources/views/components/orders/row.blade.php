@props(['number', 'type', 'guest', 'dishes', 'minutes', 'promised', 'status', 'total', 'money', 'action' => null])
@php
    $types = ['delivery' => ['bike', __('Delivery')], 'pickup' => ['shopping-bag', __('Pickup')], 'dine_in' => ['utensils', __('Table')]];
    $late = $minutes > $promised;
    $chips = ['new' => ['neutral', 'ring', __('New')], 'cooking' => ['accent', 'half', __('Cooking')], 'ready' => ['primary', 'tick', __('Ready')], 'late' => ['danger', 'late', __('Late')]];
    [$tone, $shape, $text] = $chips[$late && $status !== 'ready' ? 'late' : $status];
@endphp
<tr>
    <td><div class="order-id"><span class="font-display text-lg font-bold tabular-nums" dir="ltr">{{ $number }}</span><span class="flex items-center gap-1.5 whitespace-nowrap text-sm text-ink-soft"><x-ui.icon :name="$types[$type][0]" class="size-4 shrink-0" /><span>{{ $types[$type][1] }}</span></span></div></td>
    <td><span class="order-dishes font-semibold" dir="auto" title="{{ $guest }}">{{ $guest }}</span><span class="order-dishes order-second text-sm text-ink-soft" dir="auto" title="{{ $dishes }}">{{ $dishes }}</span></td>
    <td><span class="whitespace-nowrap font-semibold tabular-nums">{{ __(':n min', ['n' => $minutes]) }}</span><span class="order-bar meter mt-1.5 h-1.5! w-20"><span style="width: {{ min(100, $minutes / $promised * 100) }}%; background: var(--color-{{ $late ? 'danger' : 'accent' }})"></span></span></td>
    <td><x-ui.chip :tone="$tone" :shape="$shape">{{ $text }}</x-ui.chip></td>
    <td class="num font-semibold"><x-money :minor="$total" :format="$money" /></td>
    <td><div class="flex justify-end gap-2">@if ($action)<x-ui.button class="whitespace-nowrap px-4!">{{ $action }}</x-ui.button>@endif<x-ui.button variant="quiet" icon="ellipsis" :label="__('More for order :n', ['n' => $number])" /></div></td>
</tr>
