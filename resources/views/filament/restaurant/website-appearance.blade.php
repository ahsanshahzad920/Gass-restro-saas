<x-filament-panels::page>
    @php($active = $this->activeKey())
    @php($site = $this->site())
    <section aria-labelledby="themes-title" class="grid gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="themes-title" class="text-lg font-bold">{{ __('Theme') }}</h2>
            <p class="text-sm text-ink-soft">
                @if ($site->is_published)
                    {{ __('Your website is on:') }} <a href="{{ tenant()->url() }}" target="_blank" rel="noopener" class="font-semibold underline">{{ tenant()->url() }}</a>
                @else
                    {{-- Unpublished: visitors still see the site, but search engines are kept away until it is published. --}}
                    {{ __('Your website is open to anyone with the link (full site, menu and ordering) but hidden from search engines:') }} <a href="{{ tenant()->url() }}" target="_blank" rel="noopener" class="font-semibold underline">{{ tenant()->url() }}</a>.
                    {{ __('Publish it in Website settings to let Google list it.') }}
                @endif
            </p>
        </div>
        <ul class="grid gap-4 md:grid-cols-3">
            @foreach ($this->themes() as $key => $theme)
                <li @class(['panel grid content-start overflow-hidden', 'ring-2 ring-primary' => $key === $active])>
                    <img src="{{ $theme->previewUrl() }}" alt="{{ __('Preview of the :name theme', ['name' => $theme->name]) }}" class="aspect-[16/10] w-full bg-sunken object-cover object-top" loading="lazy" width="640" height="400">
                    <div class="grid gap-3 p-4">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-lg font-bold">{{ $theme->name }}</h3>
                            @if ($key === $active)<span class="pill">{{ __('Active') }}</span>@endif
                        </div>
                        <p class="text-sm text-ink-soft">{{ __($theme->description) }}</p>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ $this->previewLink($key) }}" target="_blank" rel="noopener" class="btn btn-quiet">{{ __('Preview') }}</a>
                            @if ($key !== $active)
                                <x-filament::button wire:click="activate('{{ $key }}')" wire:confirm="{{ __('Switch the website to :name? Your content is kept.', ['name' => $theme->name]) }}">{{ __('Activate') }}</x-filament::button>
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    <form wire:submit="save" class="grid gap-6">
        {{ $this->form }}
        <div class="flex flex-wrap gap-3">
            <x-filament::button type="submit">{{ __('Save') }}</x-filament::button>
            <x-filament::button color="gray" wire:click="resetBranding" wire:confirm="{{ __('Use the theme’s own colours and fonts again?') }}">{{ __('Reset to theme defaults') }}</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
