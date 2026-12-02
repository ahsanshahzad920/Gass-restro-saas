<x-filament-panels::page>
    @if (method_exists($this, 'branchOptions'))
        <label class="flex max-w-sm flex-col gap-1">
            <span class="font-medium">{{ __('Settings for') }}</span>
            <select wire:model.live="branch" class="input">
                <option value="">{{ __('The whole restaurant') }}</option>
                @foreach ($this->branchOptions() as $id => $name)
                    <option value="{{ $id }}">{{ __('Branch: :name', ['name' => $name]) }}</option>
                @endforeach
            </select>
        </label>
    @endif

    {{-- A sticky "Unsaved changes · Discard · Save" bar appears only once something changed. --}}
    <form wire:submit="save" class="grid gap-6"
        x-data="{ initial: null, dirty: false,
            snap() { const c = (v) => Array.isArray(v) ? v.map(c) : (v && typeof v === 'object' ? Object.keys(v).sort().reduce((o, k) => { const x = c(v[k]); if (x !== null && x !== '' && !(Array.isArray(x) && !x.length) && !(typeof x === 'object' && x && !Array.isArray(x) && !Object.keys(x).length)) o[k] = x; return o }, {}) : (typeof v === 'number' || typeof v === 'boolean' ? String(v) : v)); return JSON.stringify(c($wire.data ?? {})) } }"
        x-init="setTimeout(() => { initial = snap() }, 600); $wire.$watch('data', () => { dirty = initial !== null && snap() !== initial })"
        x-on:form-saved.window="initial = snap(); dirty = false"
        x-on:beforeunload.window="if (dirty) { $event.preventDefault(); $event.returnValue = '' }">
        {{ $this->form }}

        @if (method_exists($this, 'intro') && $this->intro())
            <p class="text-ink-soft">{{ $this->intro() }}</p>
        @endif

        <div x-show="dirty" x-cloak x-transition.opacity class="c-savebar" role="region" aria-label="{{ __('Unsaved changes') }}">
            <span class="flex items-center gap-2 text-sm font-semibold text-[var(--text-strong)]"><span class="size-2 rounded-full bg-[var(--coral-500)]"></span>{{ __('Unsaved changes') }}</span>
            <span class="ms-auto flex gap-2">
                <button type="button" class="c-btn c-btn-secondary" x-on:click="dirty = false; window.location.reload()">{{ __('Discard') }}</button>
                <button type="submit" class="c-btn c-btn-primary" x-on:click="setTimeout(() => { initial = snap(); dirty = false }, 800)">{{ __('Save') }}</button>
            </span>
        </div>
        <noscript><x-filament::button type="submit">{{ __('Save') }}</x-filament::button></noscript>
    </form>
</x-filament-panels::page>
