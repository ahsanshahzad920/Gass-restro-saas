@props(['title', 'scene' => 'orders', 'level' => 3])
<div {{ $attributes->class('grid justify-items-center px-6 py-10 text-center') }}>
    <x-dynamic-component :component="'scenes.'.$scene" class="h-36 w-auto" />
    <h{{ $level }} class="mt-5 text-xl font-bold">{{ $title }}</h{{ $level }}>
    <div class="mt-1.5 max-w-md text-ink-soft">{{ $slot }}</div>
    @isset($action)<div class="mt-5">{{ $action }}</div>@endisset
</div>
