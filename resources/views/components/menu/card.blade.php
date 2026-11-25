{{--
    A dish on the public menu.
    $photo: null, or [src, alt, width, focal]. $style: plate or photo. Without a photo both styles
    become a clean text card.
--}}
@props(['id', 'name', 'money', 'sizes', 'description' => null, 'photo' => null, 'style' => 'plate', 'tags' => [], 'spice' => 0, 'extras' => [], 'sold' => false, 'level' => 3])
@php
    $plate = $photo && $style === 'plate';
    $focal = $photo['focal'] ?? null;
@endphp
<div class="dish-host">
    <article {{ $attributes->class(['dish', 'dish-plated' => $plate, 'dish-sold' => $sold]) }} data-money='@json($money->forBrowser())' aria-labelledby="{{ $id }}-name">
        @if ($photo && $style === 'photo')
            <div class="dish-photo" @if ($photo['width'] < 500) data-small @endif>@if ($photo['width'] < 500)<img src="{{ $photo['src'] }}" alt="" aria-hidden="true">@endif<img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" loading="lazy" decoding="async" style="object-position: {{ $focal?->css() ?? '50% 50%' }}"></div>
        @endif
        <div class="dish-text">
            <h{{ $level }} class="dish-name" id="{{ $id }}-name" dir="auto">{{ $name }}</h{{ $level }}>
            @if ($description)<p class="mt-2 text-ink-soft" dir="auto">{{ $description }}</p>@endif
            @if ($tags || $spice)
                <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1.5 text-sm font-semibold">
                    @foreach ($tags as $tag)<span class="flex items-center gap-1.5"><x-ui.icon name="leaf" class="size-4 shrink-0 text-primary-ink" />{{ $tag }}</span>@endforeach
                    @if ($spice)<span class="flex items-center text-danger" role="img" aria-label="{{ __('Spice level :n of 3', ['n' => $spice]) }}">@for ($i = 1; $i <= 3; $i++)<x-ui.icon name="flame" class="size-4 {{ $i > $spice ? 'opacity-30' : '' }}" />@endfor</span>@endif
                </p>
            @endif
            <div class="dish-under">
                @if (count($sizes) > 1)
                    <fieldset class="mt-4"><legend class="sr-only">{{ __('Size') }}</legend><div class="flex flex-wrap gap-2">@foreach ($sizes as $label => $minor)<label class="pill"><input type="radio" name="{{ $id }}-size" value="{{ $loop->index }}" data-size="{{ $minor }}" @checked($loop->first) @disabled($sold)><span>{{ $label }}</span></label>@endforeach</div></fieldset>
                @else
                    <span hidden data-size="{{ reset($sizes) }}"></span>
                @endif
                @if ($extras)
                    <details class="mt-4"><summary class="link inline-block">{{ trans_choice('{1} :count extra|[2,*] :count extras', count($extras)) }}</summary>
                        <div class="mt-3 grid max-h-64 gap-2.5 overflow-y-auto pe-1" tabindex="0" role="group" aria-label="{{ __('Extras') }}">@foreach ($extras as $label => $minor)<label class="flex items-start gap-3"><input type="checkbox" class="tick" data-extra="{{ $minor }}" @disabled($sold)><span class="min-w-0 grow" dir="auto">{{ $label }}</span>@if ($minor)<span class="shrink-0 text-ink-soft">+<x-money :minor="$minor" :format="$money" /></span>@endif</label>@endforeach</div></details>
                @endif
            </div>
        </div>
        @if ($plate)
            <div class="dish-plate"><img src="{{ $photo['src'] }}" alt="{{ $photo['alt'] }}" loading="lazy" decoding="async" style="object-position: {{ $focal?->css() ?? '50% 50%' }}"></div>
        @endif
        <div class="dish-foot">
            <bdi class="dish-price" data-total>{{ $money->format(reset($sizes)) }}</bdi>
            @if ($sold)
                <x-ui.chip tone="neutral" shape="bar">{{ __('Sold out today') }}</x-ui.chip>
            @else
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.button variant="quiet" icon="minus" :label="__('One less')" data-step="-1" disabled />
                    <output class="w-8 text-center text-lg font-bold tabular-nums" aria-label="{{ __('Quantity') }}">1</output>
                    <x-ui.button variant="quiet" icon="plus" :label="__('One more')" data-step="1" />
                    <x-ui.button icon="shopping-bag">{{ __('Add') }}</x-ui.button>
                </div>
            @endif
        </div>
    </article>
</div>
