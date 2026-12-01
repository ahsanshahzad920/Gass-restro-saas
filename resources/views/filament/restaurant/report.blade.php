@php($columns = $this->columns())
@php($rows = $this->rows())
@php($chart = $this->chart())
<x-filament-panels::page>
    <div class="flex flex-wrap items-end gap-4">
        <label class="grid gap-1"><span class="font-medium">{{ __('Branch') }}</span>
            <select wire:model.live="branch" class="input"><option value="">{{ __('All branches') }}</option>@foreach ($this->branchOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
        </label>
        <label class="grid gap-1"><span class="font-medium">{{ __('From business day') }}</span><input type="date" wire:model.live="from" class="input"></label>
        <label class="grid gap-1"><span class="font-medium">{{ __('Until') }}</span><input type="date" wire:model.live="until" class="input"></label>
    </div>

    @if ($chart && $chart['labels'] !== [])
        <x-chart.bars :title="$chart['title']" :labels="$chart['labels']" :series="$chart['series']"
            :format="($chart['money'] ?? false) ? fn ($v) => \App\Filament\Restaurant\Concerns\Money::format((int) $v) : null" :scale="($chart['money'] ?? false) ? 100 : 1" />
    @endif

    <section class="panel p-4" aria-label="{{ $this->getTitle() }}">
        <div class="scroll" tabindex="0" role="region" aria-label="{{ __('Report table') }}">
            <table class="grid-table">
                <thead><tr>@foreach ($columns as [$label, $type])<th scope="col" @class(['num' => $type !== 'text'])>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>@foreach ($columns as $key => [$label, $type])<td @class(['num' => $type !== 'text'])>{{ $this->display($type, $row[$key] ?? '') }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($columns) }}" class="text-ink-soft">{{ __('Nothing in this period.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-filament-panels::page>
