@props(['groups'])
{{-- Ctrl+K. $groups: heading => [[label, url, icon, extra search words]] --}}
<dialog class="dialog mt-[12vh]! p-0!" data-palette data-dismissable aria-label="{{ __('Find or go to') }}">
    <div class="flex items-center gap-3 border-b border-line px-5"><x-ui.icon name="search" class="size-5 shrink-0 text-ink-soft" />
        <input type="text" role="combobox" aria-expanded="true" aria-controls="palette-list" aria-autocomplete="list" aria-label="{{ __('Find or go to') }}" placeholder="{{ __('Find or go to') }}" autocomplete="off" spellcheck="false" class="min-h-14 w-full min-w-0 bg-transparent text-lg outline-none placeholder:text-ink-soft"></div>
    <div id="palette-list" role="listbox" aria-label="{{ __('Results') }}" class="max-h-[50vh] overflow-y-auto p-2">
        @foreach ($groups as $heading => $items)
            <div role="group" aria-label="{{ $heading }}"><p class="px-3 pb-1 pt-3 text-sm text-ink-soft" aria-hidden="true">{{ $heading }}</p>
                @foreach ($items as [$label, $url, $icon, $words])
                    <div role="option" id="palette-{{ $loop->parent->index }}-{{ $loop->index }}" aria-selected="false" data-url="{{ $url }}" data-words="{{ $label }} {{ $heading }} {{ $words }}" class="flex cursor-pointer items-center gap-3 rounded-xl px-3 py-2.5 font-semibold hover:bg-sunken aria-selected:bg-primary aria-selected:text-on-primary"><x-ui.icon :name="$icon" class="size-5 shrink-0" />{{ $label }}</div>
                @endforeach
            </div>
        @endforeach
    </div>
    <p data-palette-none hidden class="px-5 pb-6 pt-2 text-center text-ink-soft">{{ __('Nothing matches. Try another word.') }}</p>
</dialog>
