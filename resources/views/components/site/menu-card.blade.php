{{-- One dish on the menu page. Layout "list" (photo right, best for long menus and phones) or "grid" (4:3 photo
     on top). Name and description clamp to 2 lines; badges come from the dish's own data; price and the
     action sit on the bottom row. "+" turns into a − qty + stepper once a plain dish is in the cart; dishes with
     options open the item sheet. Sold out: greyed with the time it comes back. No photo: a text-only card. --}}
@props(['item', 'qty' => 0, 'format', 'layout' => 'list'])
@php
    $badges = \App\Support\Website\ItemBadges::for($item);
    $photo = $item->photoUrl();
    $soldOut = (bool) $item->sold_out_until?->isFuture();
    $backAt = $soldOut && $item->sold_out_until->isToday() ? $item->sold_out_until->setTimezone(config('app.timezone'))->format(app()->getLocale() === 'en' ? 'g a' : 'H:i') : null;
    $hasOptions = $item->variations->where('is_active', true)->isNotEmpty() || $item->addonGroups->isNotEmpty();
    $from = $item->variations->where('is_active', true)->min('price_minor');
@endphp
<li @class(['mc', 'mc-'.$layout, 'is-out' => $soldOut, 'no-photo' => ! $photo]) wire:key="item-{{ $item->id }}" data-name="{{ mb_strtolower($item->name) }}">
    <button type="button" class="mc-open" wire:click="open({{ $item->id }})" @disabled($soldOut) aria-label="{{ __('View :item', ['item' => $item->name]) }}"></button>
    @if ($photo)
        <div class="mc-photo">
            <img src="{{ $photo }}" alt="" loading="lazy" decoding="async" width="640" height="480">
        </div>
    @endif
    <div class="mc-body">
        <h3 class="mc-name">{{ $item->name }}</h3>
        @if ($item->description)<p class="mc-desc">{{ $item->description }}</p>@endif
        @if ($badges !== [] || $item->prep_minutes)
            <ul class="mc-badges" aria-label="{{ __('About this dish') }}">
                @foreach (array_slice($badges, 0, 4) as $b)
                    <li class="mc-badge mc-badge-{{ $b['key'] }}"><x-ui.icon :name="$b['icon']" class="size-3.5" />{{ $b['label'] }}@if (($b['level'] ?? 0) > 1) <span aria-hidden="true">×{{ $b['level'] }}</span>@endif</li>
                @endforeach
                @if ($item->prep_minutes)<li class="mc-badge"><x-ui.icon name="clock" class="size-3.5" />{{ __(':n min', ['n' => $item->prep_minutes]) }}</li>@endif
            </ul>
        @endif
        <div class="mc-foot">
            <p class="mc-price">
                @if ($soldOut)
                    <span class="mc-out">{{ $backAt ? __('Available from :time', ['time' => $backAt]) : __('Sold out') }}</span>
                @else
                    @if ($from !== null)<span class="mc-from">{{ __('from') }}</span> <x-money :minor="(int) $from" :format="$format" />@else<x-money :minor="$item->price_minor" :format="$format" />@endif
                    @if ((int) $item->compare_at_minor > $item->price_minor)<s class="mc-was"><x-money :minor="(int) $item->compare_at_minor" :format="$format" /></s>@endif
                @endif
            </p>
            @if ($soldOut)
                <button type="button" class="mc-add" disabled aria-label="{{ __(':item is sold out', ['item' => $item->name]) }}"><x-ui.icon name="plus" class="size-5" /></button>
            @elseif ($qty > 0 && ! $hasOptions)
                <div class="mc-stepper" role="group" aria-label="{{ __('Quantity of :item', ['item' => $item->name]) }}">
                    <button type="button" wire:click="decrement({{ $item->id }})" aria-label="{{ __('One fewer :item', ['item' => $item->name]) }}"><x-ui.icon name="minus" class="size-4" /></button>
                    <span aria-live="polite">{{ $qty }}</span>
                    <button type="button" wire:click="add({{ $item->id }})" aria-label="{{ __('One more :item', ['item' => $item->name]) }}"><x-ui.icon name="plus" class="size-4" /></button>
                </div>
            @else
                <button type="button" class="mc-add" wire:click="add({{ $item->id }})" aria-label="{{ __('Add :item', ['item' => $item->name]) }}" x-on:click="$el.classList.remove('is-pulse'); void $el.offsetWidth; $el.classList.add('is-pulse')"><x-ui.icon name="plus" class="size-5" /></button>
            @endif
        </div>
    </div>
</li>
