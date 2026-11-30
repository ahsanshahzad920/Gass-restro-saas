@php($s = $this->stats())
<x-filament-panels::page>
    <div class="flex flex-wrap items-end gap-4">
        <label class="grid gap-1"><span class="font-medium">{{ __('Branch') }}</span>
            <select wire:model.live="branch" class="input"><option value="">{{ __('All branches') }}</option>@foreach ($this->branchOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
        </label>
        <label class="grid gap-1"><span class="font-medium">{{ __('From') }}</span><input type="date" wire:model.live="from" class="input"></label>
        <label class="grid gap-1"><span class="font-medium">{{ __('Until') }}</span><input type="date" wire:model.live="until" class="input"></label>
    </div>

    <div class="grid gap-4 sm:grid-cols-3 lg:grid-cols-6">
        @foreach ([['Bookings', $s['bookings']], ['Guests seated', $s['covers']], ['Average party', $s['average_party']], ['No-show rate', $s['no_show_rate'].'%'], ['Cancelled', $s['cancelled']], ['Average walk-in wait', $s['average_wait'] === null ? '—' : trans_choice(':count min|:count min', $s['average_wait'], ['count' => $s['average_wait']])]] as [$label, $value])
            <div class="panel p-4"><p class="text-ink-soft">{{ __($label) }}</p><p class="text-2xl font-bold tabular-nums">{{ $value }}</p></div>
        @endforeach
    </div>

    @if ($s['by_day'] !== [])
        <x-chart.bars :title="__('Guests per day')" :labels="array_map(fn ($d) => \Carbon\CarbonImmutable::parse($d['day'])->format('d M'), $s['by_day'])"
            :series="[__('Guests') => array_map(fn ($d) => $d['covers'], $s['by_day']), __('Bookings') => array_map(fn ($d) => $d['bookings'], $s['by_day'])]" />
    @endif

    <section class="panel p-6" aria-labelledby="by-status">
        <h2 id="by-status" class="text-lg font-bold">{{ __('By status') }}</h2>
        <table class="grid-table mt-3"><thead><tr><th scope="col">{{ __('Status') }}</th><th scope="col" class="num">{{ __('Bookings') }}</th></tr></thead>
            <tbody>@foreach ($s['by_status'] as $status => $count)<tr><th scope="row">{{ __(ucfirst(str_replace('_', ' ', $status))) }}</th><td class="num">{{ $count }}</td></tr>@endforeach</tbody>
        </table>
    </section>
</x-filament-panels::page>
