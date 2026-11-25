@props(['number', 'text', 'count' => 1])
{{--
    Seen: drops in like a docket, rings three times, then keeps a solid edge. With reduced motion the
    edge is heavier instead. Heard: a two-note bell, unless muted. Read out: through a live region.
    It stays until someone presses the button.
--}}
<div>
    <p class="sr-only" role="alert" data-order-live></p>
    <div class="new-order flex flex-wrap items-center gap-x-5 gap-y-3 px-5 py-4" data-order-cue data-count="{{ $count }}" data-say="{{ __('New order :number. :text', ['number' => $number, 'text' => $text]) }}" hidden>
        <x-ui.icon name="bell-ring" class="size-7 shrink-0" />
        <p class="min-w-0 grow leading-snug"><span class="block font-display text-xl font-bold">{{ __('New order') }} <bdi dir="ltr">{{ $number }}</bdi></span><span class="break-words">{{ $text }}</span></p>
        <x-ui.button data-order-seen>{{ __('Got it') }}</x-ui.button>
    </div>
</div>
