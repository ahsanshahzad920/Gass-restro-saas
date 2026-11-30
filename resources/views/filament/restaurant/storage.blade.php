<x-filament-panels::page>
    @php($usage = $this->usage())
    <section class="panel grid gap-3 p-6" aria-labelledby="storage-title">
        <h2 id="storage-title" class="text-lg font-bold">{{ __('Storage used') }}</h2>
        @if ($usage['limit'] === null)
            <p>{{ __(':used used. Your plan has no storage limit.', ['used' => \App\Support\Media\MediaQuota::human($usage['used'])]) }}</p>
        @else
            <x-ui.meter :label="__('Storage used')" :value="$usage['percent']"
                :text="__(':used of :limit', ['used' => \App\Support\Media\MediaQuota::human($usage['used']), 'limit' => \App\Support\Media\MediaQuota::human($usage['limit'])])" />
            @if ($usage['full'])
                <x-ui.alert tone="danger">{{ __('Storage is full. New photos cannot be added until you delete some or move to a bigger plan.') }}</x-ui.alert>
            @elseif ($usage['percent'] >= 80)
                <x-ui.alert tone="accent">{{ __('Storage is almost full.') }}</x-ui.alert>
            @endif
        @endif
        <p class="text-ink-soft">{{ __('Photos keep the same upload rules everywhere: JPG, PNG or WebP, up to 5 MB each.') }}</p>
    </section>

    {{ $this->table }}
</x-filament-panels::page>
