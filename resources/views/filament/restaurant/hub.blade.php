@php($k = $this->kpis())
@php($money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m))
<x-filament-panels::page>
    <div wire:poll.60s class="flex flex-wrap items-center gap-3">
        <label class="flex items-center gap-2"><span class="font-medium">{{ __('Branch') }}</span>
            <select wire:model.live="branch" class="input">@foreach ($this->branchOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
        </label>
        <p class="text-ink-soft">{{ __('Business day :date', ['date' => $k['business_day']->format('l j F')]) }}</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <div class="panel p-4"><p class="text-ink-soft">{{ __('Sales') }}</p><p class="text-3xl font-extrabold tabular-nums">{{ $money($k['sales']) }}</p>
            @if ($k['vs_last_week'] !== null)<p class="text-ink-soft">{{ __(':n% vs same day last week', ['n' => ($k['vs_last_week'] > 0 ? '+' : '').$k['vs_last_week']]) }}</p>@endif</div>
        <div class="panel p-4"><p class="text-ink-soft">{{ __('Orders') }}</p><p class="text-3xl font-extrabold tabular-nums">{{ $k['orders'] }}</p><p class="text-ink-soft">{{ __(':n still open', ['n' => $k['open_orders']]) }}</p></div>
        <div class="panel p-4"><p class="text-ink-soft">{{ __('Average ticket') }}</p><p class="text-3xl font-extrabold tabular-nums">{{ $money($k['average']) }}</p></div>
        <div class="panel p-4"><p class="text-ink-soft">{{ __('Tables in use') }}</p><p class="text-3xl font-extrabold tabular-nums">{{ $k['open_tables'] }} / {{ $k['tables'] }}</p></div>
        <div class="panel p-4"><p class="text-ink-soft">{{ __('Low stock') }}</p><p class="text-3xl font-extrabold tabular-nums">{{ count($k['low_stock']) }}</p>
            @if ($k['low_stock'] !== [])<p class="text-ink-soft">{{ implode(', ', array_slice($k['low_stock'], 0, 3)) }}</p>@endif</div>
    </div>

    <div class="grid gap-4 lg:grid-cols-[2fr_1fr]">
        <x-chart.bars :title="__('Sales, last 7 days')" :labels="$k['week_labels']" :series="[__('Sales') => $k['week_sales']]" :format="fn ($v) => $money($v)" :scale="100" />
        <section class="panel p-6" aria-labelledby="top-today">
            <h2 id="top-today" class="text-lg font-bold">{{ __('Best sellers today') }}</h2>
            <ol class="mt-3 grid gap-2">
                @forelse ($k['top'] as $row)
                    <li class="flex justify-between gap-3"><span>{{ $row['name'] }}</span><span class="tabular-nums">{{ (int) $row['qty'] }} · {{ $money($row['revenue']) }}</span></li>
                @empty
                    <li class="text-ink-soft">{{ __('No sales yet today.') }}</li>
                @endforelse
            </ol>
        </section>
    </div>
</x-filament-panels::page>
