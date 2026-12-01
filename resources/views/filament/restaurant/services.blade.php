<x-filament-panels::page>
    @if ($this->pushMissingAccount())
        <div role="alert" class="panel flex items-center gap-3 border-l-4 border-danger p-4"><x-ui.icon name="triangle-alert" class="size-5 text-danger" /><p><strong>{{ __('Push is off – upload a service account file') }}</strong> <span class="text-ink-soft">{{ __('Firebase is selected, but no service-account JSON is saved, so push messages are only logged.') }}</span></p></div>
    @endif
    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($this->cards() as $channel => $card)
            <section class="panel grid content-start gap-4 p-5" aria-labelledby="ch-{{ $channel }}" wire:key="ch-{{ $channel }}">
                <header class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="grid size-11 place-items-center rounded-xl bg-primary-soft text-on-primary-soft"><x-ui.icon :name="$card['icon']" class="size-5" /></span>
                        <div><h2 id="ch-{{ $channel }}" class="text-lg font-bold">{{ $card['label'] }}</h2><p class="text-sm text-ink-soft">{{ $card['hint'] }}</p></div>
                    </div>
                    <label class="flex min-h-11 items-center gap-2"><input type="checkbox" wire:model="channels.{{ $channel }}.enabled" class="size-5"><span class="text-sm font-medium">{{ __('Active') }}</span></label>
                </header>

                @if ($channel !== 'database')
                    <label class="grid gap-1"><span class="font-medium">{{ __('Provider') }}</span>
                        <select wire:model.live="channels.{{ $channel }}.driver" class="input">@foreach ($this->driverOptions($channel) as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                    @foreach ($this->fields($channel) as $name => $field)
                        <label class="grid gap-1"><span class="font-medium">{{ $field['label'] }}@if ($field['required'] ?? false) <span aria-hidden="true">*</span>@endif</span>
                            @if ($field['file'] ?? false)
                            <input type="file" accept="application/json,.json" wire:model="uploads.{{ $channel }}.{{ $name }}" class="input">
                            @if ($this->hasSecret($channel, $name))<span class="text-sm text-ink-soft">{{ __('Saved. Upload a new file to replace it.') }}</span>@endif
                            @else
                            <input type="{{ ($field['secret'] ?? false) ? 'password' : 'text' }}" autocomplete="off" wire:model="channels.{{ $channel }}.config.{{ $name }}" class="input"
                                @if (($field['secret'] ?? false) && $this->hasSecret($channel, $name)) placeholder="{{ __('Saved. Leave empty to keep it.') }}" @endif>
                            @endif</label>
                    @endforeach
                    <label class="grid gap-1"><span class="font-medium">{{ $channel === 'mail' ? __('Send the test to (email)') : ($channel === 'push' ? __('Send the test to (device token)') : __('Send the test to (phone)')) }}</span>
                        <input type="text" wire:model="testTo.{{ $channel }}" class="input"></label>
                @endif

                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary" wire:click="save('{{ $channel }}')">{{ __('Save') }}</button>
                    <button type="button" class="btn btn-quiet" wire:click="test('{{ $channel }}')"><x-ui.icon name="send" class="size-4" />{{ __('Send test') }}</button>
                </div>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
