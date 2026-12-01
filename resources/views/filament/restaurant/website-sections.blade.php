<x-filament-panels::page>
    @php($labels = $this->labels())
    @php($links = $this->contentLinks())
    <p class="text-ink-soft">{{ __('Drag sections (or use the arrows) to change the order of your home page. Headings are optional; empty means the theme’s own wording.') }}</p>
    <ol class="grid gap-2" x-data x-sort="$wire.reorder(Array.from($el.children).map((li) => li.dataset.key))" aria-label="{{ __('Sections') }}">
        @foreach ($rows as $i => $row)
            @php($key = $row['key'])
            <li class="panel p-3" data-key="{{ $key }}" x-sort:item wire:key="section-{{ $key }}">
                <div class="flex flex-wrap items-center gap-3">
                    <span x-sort:handle class="grid size-9 cursor-grab place-items-center text-ink-soft" aria-hidden="true"><x-ui.icon name="grip-vertical" class="size-5" /></span>
                    <label class="flex min-h-11 items-center gap-2">
                        <input type="checkbox" class="size-5" wire:model="rows.{{ $i }}.visible" wire:change="save(false)" @disabled($this->locked($key))>
                        <span class="font-semibold">{{ $labels[$key] ?? $key }}</span>
                    </label>
                    @unless ($this->supported($key))
                        <span class="pill">{{ __('Not used by this theme') }}</span>
                    @endunless
                    <span class="ms-auto flex items-center gap-1">
                        @if (isset($links[$key]))<a href="{{ $links[$key] }}" class="btn btn-quiet min-h-9 px-3 text-sm">{{ __('Edit content') }}</a>@endif
                        <button type="button" class="btn btn-quiet min-h-9 px-3 text-sm" wire:click="$set('editing', '{{ $this->editing === $key ? '' : $key }}')" aria-expanded="{{ $this->editing === $key ? 'true' : 'false' }}">{{ __('Headings') }}</button>
                        <button type="button" class="btn btn-quiet min-h-9 px-2" wire:click="move({{ $i }}, -1)" @disabled($i === 0) aria-label="{{ __('Move :name up', ['name' => $labels[$key] ?? $key]) }}"><x-ui.icon name="chevron-up" class="size-4" /></button>
                        <button type="button" class="btn btn-quiet min-h-9 px-2" wire:click="move({{ $i }}, 1)" @disabled($i === count($rows) - 1) aria-label="{{ __('Move :name down', ['name' => $labels[$key] ?? $key]) }}"><x-ui.icon name="chevron-down" class="size-4" /></button>
                    </span>
                </div>
                @if ($this->editing === $key)
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        @foreach ($this->languages() as $code)
                            <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Heading') }} ({{ strtoupper($code) }})</span><input type="text" class="input" maxlength="120" dir="auto" wire:model="rows.{{ $i }}.heading.{{ $code }}"></label>
                            <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Small text above / below') }} ({{ strtoupper($code) }})</span><input type="text" class="input" maxlength="200" dir="auto" wire:model="rows.{{ $i }}.subheading.{{ $code }}"></label>
                        @endforeach
                        <div><x-filament::button wire:click="save">{{ __('Save headings') }}</x-filament::button></div>
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
</x-filament-panels::page>
