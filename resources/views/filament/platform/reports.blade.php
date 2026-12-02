<x-filament-panels::page>
    <div class="flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4 dark:bg-gray-900">
        <label class="grid gap-1 text-sm font-semibold">{{ __('From') }}<input type="date" wire:model.live="from" class="fi-input rounded-lg border px-3 py-2"></label>
        <label class="grid gap-1 text-sm font-semibold">{{ __('Until') }}<input type="date" wire:model.live="until" class="fi-input rounded-lg border px-3 py-2"></label>
        <label class="grid gap-1 text-sm font-semibold">{{ __('Currency') }}
            <select wire:model.live="currency" class="fi-input rounded-lg border px-3 py-2"><option value="AUD">AUD</option><option value="USD">USD</option></select>
        </label>
        <label class="flex items-center gap-2 pb-2 text-sm font-semibold"><input type="checkbox" wire:model.live="demo" class="rounded"> {{ __('Include demo data') }}</label>
    </div>
    @if (! $demo && \App\Filament\Platform\Pages\Dashboard::onlyDemoData())
    <p role="status" class="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900 dark:border-sky-800 dark:bg-white/5 dark:text-sky-200">{{ __('All current restaurants are demo data. Turn on Include demo data to see sample numbers.') }}</p>
    @endif

    <nav class="flex flex-wrap gap-1 border-b" role="tablist" aria-label="{{ __('Reports') }}">
        @foreach (\App\Filament\Platform\Pages\Reports::TABS as $key => $label)
            <button type="button" role="tab" wire:click="$set('tab', '{{ $key }}')" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                @class(['-mb-px border-b-2 px-3 py-2 text-sm font-semibold', 'border-primary-600 text-primary-700' => $tab === $key, 'border-transparent text-gray-500' => $tab !== $key])>{{ __($label) }}</button>
        @endforeach
    </nav>

    @php($r = $this->report())
    <div wire:loading.class="opacity-50" class="overflow-x-auto rounded-xl border bg-white dark:bg-gray-900">
        <table class="w-full text-sm">
            <caption class="sr-only">{{ __(\App\Filament\Platform\Pages\Reports::TABS[$tab] ?? '') }}</caption>
            <thead class="border-b"><tr>@foreach ($r['columns'] as $c)<th scope="col" class="whitespace-nowrap px-3 py-2.5 text-start">{{ $c }}</th>@endforeach</tr></thead>
            <tbody class="divide-y">
                @forelse ($r['rows'] as $row)
                    <tr>@foreach ($row as $i => $v)<td @class(['whitespace-nowrap px-3 py-2 tabular-nums', 'font-medium' => $i === 0, 'text-warning-700' => is_string($v) && str_starts_with($v, '⚑')])>{{ $v }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($r['columns']) }}" class="px-3 py-6 text-center text-gray-500">{{ __('No data for this period.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($r['note'])<p class="text-sm text-gray-500">{{ $r['note'] }}</p>@endif
</x-filament-panels::page>
