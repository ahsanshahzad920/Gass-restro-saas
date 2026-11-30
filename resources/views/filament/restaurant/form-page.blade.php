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

    <form wire:submit="save" class="grid gap-6">
        {{ $this->form }}

        @if (method_exists($this, 'intro') && $this->intro())
            <p class="text-ink-soft">{{ $this->intro() }}</p>
        @endif

        <div>
            <x-filament::button type="submit">{{ __('Save') }}</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
