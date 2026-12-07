@php($s = $this->summary())
@php($money = fn ($minor) => \App\Filament\Restaurant\Concerns\Money::format((int) $minor))
@php($closed = $this->closed())
<x-filament-panels::page>
    <div class="flex flex-wrap items-end gap-4">
        <label class="grid gap-1"><span class="font-medium">{{ __('Branch') }}</span>
            <select wire:model.live="branch" class="input">@foreach ($this->branchOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
        </label>
        <label class="grid gap-1"><span class="font-medium">{{ __('Business day') }}</span>
            <input type="date" wire:model.live="date" class="input">
        </label>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([['Orders', $s['orders']], ['Sales before discounts', $money($s['gross'])], ['Discounts', $money($s['discounts'])], ['Tax collected', $money($s['tax'])], ['Tips', $money($s['tips'])], ['Total taken', $money($s['net'])], ['Refunds', $money($s['refunds'])], ['Cancelled orders', $s['cancelled']]] as [$label, $value])
            <div class="panel p-4"><p class="text-ink-soft">{{ __($label) }}</p><p class="text-2xl font-bold tabular-nums">{{ $value }}</p></div>
        @endforeach
    </div>

    <section class="panel p-6" aria-labelledby="by-method">
        <h2 id="by-method" class="text-lg font-bold">{{ __('Takings by method') }}</h2>
        <table class="grid-table mt-3">
            <thead><tr><th scope="col">{{ __('Method') }}</th><th scope="col" class="num">{{ __('Payments') }}</th><th scope="col" class="num">{{ __('Amount') }}</th></tr></thead>
            <tbody>
                @forelse ($s['methods'] as $method => $row)
                    <tr><th scope="row">{{ __(ucfirst(str_replace('_', ' ', $method))) }}</th><td class="num">{{ $row['count'] }}</td><td class="num">{{ $money($row['total']) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="text-ink-soft">{{ __('No payments on this day.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="panel p-6" aria-labelledby="cash">
        <h2 id="cash" class="text-lg font-bold">{{ __('Cash') }}</h2>
        <dl class="mt-3 grid max-w-md grid-cols-2 gap-y-1">
            <dt>{{ __('Opening floats') }}</dt><dd class="text-end tabular-nums">{{ $money($s['floats']) }}</dd>
            <dt>{{ __('Cash sales less cash refunds') }}</dt><dd class="text-end tabular-nums">{{ $money($s['expected_cash'] - $s['floats'] - $s['cash_movements']) }}</dd>
            <dt>{{ __('Cash in and out') }}</dt><dd class="text-end tabular-nums">{{ $money($s['cash_movements']) }}</dd>
            <dt class="font-bold">{{ __('Expected in drawers') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($s['expected_cash']) }}</dd>
            @if ($closed)
                <dt>{{ __('Counted') }}</dt><dd class="text-end tabular-nums">{{ $money($closed->counted_cash_minor) }}</dd>
                <dt class="font-bold">{{ __('Difference') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($closed->counted_cash_minor - $closed->expected_cash_minor) }}</dd>
            @endif
        </dl>
        @if ($closed)
            <p class="mt-3 text-ink-soft">{{ __('Closed by :name at :time.', ['name' => $closed->closedBy?->name, 'time' => \App\Support\Branches\LocalTime::of($closed->closed_at)?->format('d M H:i')]) }}</p>
        @endif
    </section>
</x-filament-panels::page>
