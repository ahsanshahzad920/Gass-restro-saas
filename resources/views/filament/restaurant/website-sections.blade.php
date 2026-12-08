<x-filament-panels::page>
    @php($labels = $this->labels())
    @php($links = $this->contentLinks())
    @php($images = \App\Filament\Restaurant\Pages\WebsiteSections::IMAGES)
    <p class="text-ink-soft">{{ __('Turn sections on or off, drag them (or use the arrows) to change the order of your home page, and press Edit to change texts, buttons and images. Empty fields keep the theme’s own wording; a section with no content hides itself.') }}</p>
    <div x-data="{ all: false }">
    <label class="mb-2 flex items-center gap-2 text-sm"><input type="checkbox" class="size-4" x-model="all">{{ __('Also show sections other themes use') }}</label>
    <ol class="grid gap-2" x-sort="$wire.reorder(Array.from($el.children).map((li) => li.dataset.key))" aria-label="{{ __('Sections') }}">
        @foreach ($rows as $i => $row)
            @php($key = $row['key'])
            @php($fields = $this->fieldLabels($key))
            @php($defaults = $this->editing === $key ? $this->defaults($key) : [])
            <li class="panel p-3" data-key="{{ $key }}" x-sort:item wire:key="section-{{ $key }}" @unless ($this->supported($key)) x-show="all" x-cloak @endunless>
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
                        @if ($key === 'hero' && ! $this->hasImage('hero'))<span class="pill">{{ __('Upload a hero image (1920×900)') }}</span>@endif
                        <button type="button" class="btn btn-quiet min-h-9 px-3 text-sm" wire:click="$set('editing', '{{ $this->editing === $key ? '' : $key }}')" aria-expanded="{{ $this->editing === $key ? 'true' : 'false' }}">{{ __('Edit texts & images') }}</button>
                        @if (isset($links[$key]))<a href="{{ $links[$key][0] }}" class="btn btn-quiet min-h-9 px-3 text-sm">{{ $links[$key][1] }}</a>@endif
                        <button type="button" class="btn btn-quiet min-h-9 px-2" wire:click="move({{ $i }}, -1)" @disabled($i === 0) aria-label="{{ __('Move :name up', ['name' => $labels[$key] ?? $key]) }}"><x-ui.icon name="chevron-up" class="size-4" /></button>
                        <button type="button" class="btn btn-quiet min-h-9 px-2" wire:click="move({{ $i }}, 1)" @disabled($i === count($rows) - 1) aria-label="{{ __('Move :name down', ['name' => $labels[$key] ?? $key]) }}"><x-ui.icon name="chevron-down" class="size-4" /></button>
                    </span>
                </div>
                @if ($this->editing === $key)
                    <div class="mt-3 grid gap-4 border-t border-line pt-3">
                        {{-- Texts per language --}}
                        @foreach ($this->languages() as $code)
                            <fieldset class="grid gap-3 sm:grid-cols-2">
                                <legend class="mb-1 text-sm font-semibold">{{ __('Texts') }} ({{ strtoupper($code) }})</legend>
                                @foreach ($fields as $field => $label)
                                    <label @class(['grid gap-1', 'sm:col-span-2' => $field === 'text'])><span class="text-sm font-medium">{{ $label }}</span>
                                        @if ($field === 'text')
                                            <textarea class="input min-h-20" maxlength="600" dir="auto" placeholder="{{ $defaults[$field] ?? '' }}" wire:model.live.debounce.400ms="rows.{{ $i }}.{{ $field }}.{{ $code }}"></textarea>
                                        @else
                                            <input type="text" class="input" maxlength="{{ in_array($field, ['button', 'button2'], true) ? 40 : 200 }}" dir="auto" placeholder="{{ $defaults[$field] ?? '' }}" wire:model.live.debounce.400ms="rows.{{ $i }}.{{ $field }}.{{ $code }}">
                                        @endif
                                        @if (blank($row[$field][$code] ?? null) && filled($defaults[$field] ?? null))<span class="text-xs text-ink-soft">{{ __('Using theme default') }}</span>@endif
                                    </label>
                                @endforeach
                            </fieldset>
                        @endforeach
                        @unless ($key === 'top_bar')
                            <div class="grid gap-3 sm:grid-cols-2">
                                <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Button link') }}</span><input type="text" class="input" maxlength="300" placeholder="{{ $defaults['link'] ?? '/menu' }}" wire:model="rows.{{ $i }}.link"></label>
                                <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Second button link') }}</span><input type="text" class="input" maxlength="300" placeholder="{{ $defaults['link2'] ?? '' }}" wire:model="rows.{{ $i }}.link2"></label>
                            </div>
                        @endunless

                        {{-- Feature cards (About) --}}
                        @if ($key === 'about')
                            <fieldset class="grid gap-3">
                                <legend class="mb-1 text-sm font-semibold">{{ __('Feature cards (2 recommended)') }}</legend>
                                @foreach ($row['features'] ?? [] as $f => $feature)
                                    <div class="grid gap-2 rounded-lg border border-line p-3 sm:grid-cols-[10rem_1fr_1fr_auto]" wire:key="feature-{{ $f }}">
                                        <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Icon') }}</span>
                                            <select class="input" wire:model="rows.{{ $i }}.features.{{ $f }}.icon">@foreach (\App\Filament\Restaurant\Pages\WebsiteSections::ICONS as $icon)<option value="{{ $icon }}">{{ $icon }}</option>@endforeach</select></label>
                                        @foreach ($this->languages() as $code)
                                            <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Title') }} ({{ strtoupper($code) }})</span><input type="text" class="input" maxlength="60" dir="auto" wire:model="rows.{{ $i }}.features.{{ $f }}.title.{{ $code }}"></label>
                                            <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Short text') }} ({{ strtoupper($code) }})</span><input type="text" class="input" maxlength="160" dir="auto" wire:model="rows.{{ $i }}.features.{{ $f }}.text.{{ $code }}"></label>
                                        @endforeach
                                        <button type="button" class="btn btn-quiet self-end" wire:click="removeFeature({{ $i }}, {{ $f }})" aria-label="{{ __('Remove card') }}"><x-ui.icon name="trash-2" class="size-4" /></button>
                                    </div>
                                @endforeach
                                @if (count($row['features'] ?? []) < 3)<div><button type="button" class="btn btn-quiet" wire:click="addFeature({{ $i }})"><x-ui.icon name="plus" class="size-4" />{{ __('Add card') }}</button></div>@endif
                            </fieldset>
                        @endif

                        <div><x-filament::button wire:click="save">{{ __('Save section') }}</x-filament::button></div>

                        {{-- Images --}}
                        @foreach ($images[$key] ?? [] as $collection => [$label, $hint, $max])
                            <fieldset class="grid gap-2 border-t border-line pt-3">
                                <legend class="text-sm font-semibold">{{ __($label) }}</legend>
                                @if (! $this->hasImage($collection))<p class="text-sm font-medium text-warning-700">{{ __('No image yet: the site shows a neutral placeholder.') }}</p>@endif
                                <p class="text-sm text-ink-soft">{{ __('Recommended: :size. Up to :n. Saved as WebP, resized, with sizes for phones.', ['size' => $hint, 'n' => $max]) }}</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($this->media($collection) as $m)
                                        <span class="relative" wire:key="media-{{ $m['id'] }}"><img src="{{ $m['url'] }}" alt="" class="size-24 rounded-lg border border-line object-cover"><button type="button" class="absolute end-1 top-1 grid size-7 place-items-center rounded-full bg-white shadow" wire:click="removeImage({{ $m['id'] }})" wire:confirm="{{ __('Remove this image?') }}" aria-label="{{ __('Remove image') }}"><x-ui.icon name="x" class="size-4" /></button></span>
                                    @endforeach
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <input type="file" accept="image/png,image/jpeg,image/webp" @if ($max > 1) multiple @endif wire:model="uploads.{{ $collection }}" aria-label="{{ __($label) }}">
                                    <x-filament::button color="gray" wire:click="upload('{{ $key }}', '{{ $collection }}')" wire:loading.attr="disabled">{{ __('Upload') }}</x-filament::button>
                                </div>
                                @error("uploads.{$collection}")<p class="text-sm text-danger-600">{{ $message }}</p>@enderror
                                @error("uploads.{$collection}.*")<p class="text-sm text-danger-600">{{ $message }}</p>@enderror
                            </fieldset>
                        @endforeach

                        {{-- Item pickers --}}
                        @if ($key === 'spotlight')
                            <fieldset class="grid gap-2 border-t border-line pt-3">
                                <legend class="text-sm font-semibold">{{ __('Spotlight items (pick 3; empty = items on offer)') }}</legend>
                                <div class="grid gap-2 sm:grid-cols-3">
                                    @for ($s = 0; $s < 3; $s++)
                                        <select class="input" wire:model="spotlight.{{ $s }}" aria-label="{{ __('Item :n', ['n' => $s + 1]) }}"><option value="">{{ __('— Choose —') }}</option>@foreach ($this->itemOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                                    @endfor
                                </div>
                                <div><x-filament::button wire:click="savePicks">{{ __('Save items') }}</x-filament::button></div>
                            </fieldset>
                        @endif
                        @if ($key === 'featured_slider')
                            <fieldset class="grid gap-2 border-t border-line pt-3">
                                <legend class="text-sm font-semibold">{{ __('Special items') }}</legend>
                                <label class="flex items-center gap-2"><input type="checkbox" class="size-5" wire:model.live="specialAuto">{{ __('Automatic: bestsellers, then featured dishes') }}</label>
                                @unless ($specialAuto)
                                    <select class="input min-h-40" multiple wire:model="special" aria-label="{{ __('Special items') }}">@foreach ($this->itemOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                                    <p class="text-sm text-ink-soft">{{ __('Hold Ctrl (Cmd on Mac) to pick several.') }}</p>
                                @endunless
                                <div><x-filament::button wire:click="savePicks">{{ __('Save items') }}</x-filament::button></div>
                            </fieldset>
                        @endif
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
    </div>
</x-filament-panels::page>
