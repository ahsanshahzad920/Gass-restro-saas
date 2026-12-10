<x-filament-panels::page>
    <section class="panel grid max-w-2xl content-start gap-4 p-5" aria-labelledby="ai-h">
        <header class="flex items-start gap-3">
            <span class="grid size-11 place-items-center rounded-xl bg-primary-soft text-on-primary-soft"><x-ui.icon name="sparkles" class="size-5" /></span>
            <div>
                <h2 id="ai-h" class="text-lg font-bold">{{ __('Anthropic (Claude)') }}</h2>
                <p class="text-sm text-ink-soft">{{ __('Your own Anthropic key powers the website concierge and the AI assistant. Without a key, the concierge answers from simple rules.') }}</p>
            </div>
        </header>

        <label class="flex min-h-11 items-center gap-2">
            <input type="checkbox" wire:model="enabled" class="size-5">
            <span class="text-sm font-medium">{{ __('Use my Anthropic key') }}</span>
        </label>

        <label class="grid gap-1">
            <span class="font-medium">{{ __('API key') }}</span>
            <input type="password" autocomplete="off" wire:model="apiKey" class="input"
                   placeholder="{{ $this->hasKey() ? __('Saved (ends :last4). Leave empty to keep it.', ['last4' => $this->last4()]) : 'sk-ant-...' }}">
            @if ($this->hasKey())
                <span class="text-sm text-ink-soft">{{ __('Saved :when', ['when' => $this->savedAt() ?? '—']) }}@if ($this->savedBy()) · {{ __('by :who', ['who' => $this->savedBy()]) }}@endif. {{ __('The key is stored encrypted and never shown again.') }}</span>
            @endif
        </label>

        <label class="grid gap-1">
            <span class="font-medium">{{ __('Model') }}</span>
            <select wire:model="model" class="input">
                @foreach ($this->modelOptions() as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>

        <div class="flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" wire:click="save">{{ __('Save') }}</button>
            <button type="button" class="btn btn-quiet" wire:click="testConnection"><x-ui.icon name="plug-zap" class="size-4" />{{ __('Test connection') }}</button>
            @if ($this->hasKey())
                <button type="button" class="btn btn-quiet" wire:click="remove" wire:confirm="{{ __('Remove the saved API key?') }}"><x-ui.icon name="trash-2" class="size-4" />{{ __('Remove key') }}</button>
            @endif
        </div>
    </section>
</x-filament-panels::page>
