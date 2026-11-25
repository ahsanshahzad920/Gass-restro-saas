@props(['src', 'alt', 'focal', 'name' => 'focal'])
<div data-focal-scope {{ $attributes->class('grid grid-cols-[minmax(0,1fr)] gap-6 sm:grid-cols-[minmax(0,1fr)_9rem]') }}>
    <div>
        <div class="focal" dir="ltr" data-focal data-x="{{ $focal->x }}" data-y="{{ $focal->y }}" data-value="{{ __(':x% across, :y% down') }}">
            <img src="{{ $src }}" alt="{{ $alt }}" draggable="false">
            <button type="button" role="slider" aria-label="{{ __('Part of the photo to keep in view') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $focal->x }}" aria-valuetext="{{ __(':x% across, :y% down', ['x' => $focal->x, 'y' => $focal->y]) }}" style="left: {{ $focal->x }}%; top: {{ $focal->y }}%"></button>
        </div>
        <p class="mt-2 text-sm text-ink-soft">{{ __('Drag the ring onto the food, or use the arrow keys. Hold Shift for bigger steps.') }}</p>
        <input type="hidden" name="{{ $name }}[x]" value="{{ $focal->x }}"><input type="hidden" name="{{ $name }}[y]" value="{{ $focal->y }}">
    </div>
    <div class="flex flex-wrap gap-5 sm:block" data-focal-preview aria-hidden="true">
        <div class="dish-plate relative! top-0! end-0! w-28! sm:w-36!"><img src="{{ $src }}" alt="" style="object-position: {{ $focal->css() }}"></div>
        <div class="dish-photo w-36 max-w-full rounded-xl! sm:mt-5"><img src="{{ $src }}" alt="" style="object-position: {{ $focal->css() }}"></div>
    </div>
</div>
