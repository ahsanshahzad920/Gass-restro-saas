@props(['name' => config('app.name'), 'light' => false])
<span {{ $attributes->class(['inline-flex items-center gap-2.5 font-display text-xl font-extrabold tracking-tight', 'text-white' => $light]) }}><x-brand.mark class="size-9 shrink-0" :light="$light" />{{ $name }}</span>
