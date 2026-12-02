{{-- Restaurant overview ("Soft Coral"): this restaurant's own orders and payments, in its currency. --}}
@php
    $o = $this->overview();
    $t = $o->today();
    $rev = $o->revenueChart($revenueView);
    $cats = $o->topCategories();
    $pos = $o->pos($posPeriod);
    $orders = $o->recentOrders($ordersPeriod);
    $staff = $o->staff();
    $periods = ['daily' => __('Daily'), 'weekly' => __('Weekly'), 'monthly' => __('Monthly')];
    $orderChip = fn (\App\Enums\OrderStatus $s): string => match ($s) {
        \App\Enums\OrderStatus::Completed => 'c-chip-pos',
        \App\Enums\OrderStatus::Cancelled => 'c-chip-neg',
        \App\Enums\OrderStatus::AwaitingPayment => 'c-chip-info',
        default => 'c-chip-active',
    };
    $qrUrl = rescue(fn () => \App\Filament\Restaurant\Resources\OnlineMenuResource::getUrl(), null, false);
    $ordersUrl = rescue(fn () => \App\Filament\Restaurant\Resources\OrderResource::getUrl(), null, false);
    $paymentsUrl = rescue(fn () => \App\Filament\Restaurant\Pages\DailyFinances::getUrl(), null, false);
@endphp
<div class="c-grid">
    <x-coral.kpi class="col-span-12 sm:col-span-6 xl:col-span-3" :label="__('Today\'s revenue')" :value="$o->money($t['revenue'])" icon="lucide-banknote"
        :delta="\App\Support\Dashboard\RestaurantOverview::delta($t['revenue'], $t['revenuePrev'])" :sub="__('vs yesterday')" :menu="array_filter([__('View report') => $paymentsUrl])" />
    <x-coral.kpi class="col-span-12 sm:col-span-6 xl:col-span-3" :label="__('Orders today')" :value="number_format($t['orders'])" icon="lucide-receipt"
        :delta="\App\Support\Dashboard\RestaurantOverview::delta($t['orders'], $t['ordersPrev'])" :sub="__('vs yesterday')" :menu="array_filter([__('View orders') => $ordersUrl])" />
    <x-coral.kpi class="col-span-12 sm:col-span-6 xl:col-span-3" :label="__('Active orders')" :value="number_format($t['active'])" icon="lucide-chef-hat"
        :sub="__('not completed yet')" :menu="array_filter([__('View orders') => $ordersUrl])" />

    {{-- POS overview ring, rows 1–2 --}}
    <section class="c-card col-span-12 flex flex-col gap-4 sm:col-span-6 xl:col-span-3 xl:row-span-2" aria-labelledby="pos-t">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="pos-t" class="c-title">{{ __('POS overview') }}</h2>
            <label class="sr-only" for="pos-period">{{ __('Period') }}</label>
            <select id="pos-period" wire:model.live="posPeriod" class="rounded-full border border-[var(--control-border)] bg-[var(--card-solid)] px-3 py-1 text-[13px]">
                @foreach ($periods as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
        </div>
        <dl class="grid grid-cols-3 gap-2 text-center">
            <div class="c-tile p-2"><dt class="text-[11px] text-[var(--text-muted)]">{{ __('Total bills') }}</dt><dd class="font-bold tabular-nums text-[var(--text-strong)]">{{ number_format($pos['bills']) }}</dd></div>
            <div class="c-tile p-2"><dt class="text-[11px] text-[var(--text-muted)]">{{ __('Avg order') }}</dt><dd class="font-bold tabular-nums text-[var(--text-strong)]">{{ $o->short($pos['aov']) }}</dd></div>
            <div class="c-tile p-2"><dt class="text-[11px] text-[var(--text-muted)]">{{ __('Peak hour') }}</dt><dd class="font-bold tabular-nums text-[var(--text-strong)]">{{ $pos['peak'] ?? '—' }}</dd></div>
        </dl>
        <x-coral.ring :parts="$pos['parts']" :value="$o->short($pos['total'])" :caption="__('Total payments')" :format="fn ($v) => $o->money((int) $v)" />
        @if ($paymentsUrl)<a href="{{ $paymentsUrl }}" class="c-btn c-btn-outline mt-auto w-full">{{ __('View details') }}</a>@endif
    </section>

    {{-- Revenue bars --}}
    <section class="c-card col-span-12 xl:col-span-6" aria-labelledby="rrev-t">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="rrev-t" class="c-title">{{ __('Revenue') }}</h2>
                <p class="mt-1 flex flex-wrap items-baseline gap-2"><span class="c-value">{{ $o->money($rev['current']) }}</span>
                    @php($d = \App\Support\Dashboard\RestaurantOverview::delta($rev['current'], $rev['previous']))
                    @if ($d !== null)<span @class(['c-chip', 'c-chip-pos' => $d >= 0, 'c-chip-neg' => $d < 0])>{{ $d >= 0 ? '↑' : '↓' }} {{ number_format(abs($d), 1) }}%</span>@endif
                    <span class="text-[13px] text-[var(--text-muted)]">{{ $revenueView === 'yearly' ? __('this year vs previous year') : __('this month vs previous month') }}</span></p>
            </div>
            <x-coral.seg model="revenueView" :current="$revenueView" :label="__('Period')" :options="['monthly' => __('Monthly'), 'yearly' => __('Yearly')]" />
        </div>
        @if (array_sum($rev['values']) > 0)
            <x-coral.bars class="mt-5" :labels="$rev['labels']" :values="$rev['values']" :format="fn ($v) => $o->short($v)" />
        @else
            <p class="mt-5 c-tile px-4 py-10 text-center text-sm text-[var(--text-muted)]">{{ __('No sales yet. Revenue appears here after your first order.') }}</p>
        @endif
    </section>

    {{-- Top categories --}}
    <section class="c-card col-span-12 sm:col-span-6 xl:col-span-3" aria-labelledby="cats-t">
        <h2 id="cats-t" class="c-title">{{ __('Top categories') }}</h2>
        <p class="c-label">{{ __('Share of sales in the selected period') }}</p>
        <ul class="mt-4 grid grid-cols-[minmax(0,1fr)] gap-2">
            @forelse ($cats as $c)
                <li class="c-tile flex items-center gap-3 p-2.5">
                    @if ($c['image'])<img src="{{ $c['image'] }}" alt="" class="size-11 shrink-0 rounded-full object-cover">
                    @else<span class="grid size-11 shrink-0 place-items-center rounded-full bg-[var(--coral-100)] font-bold text-[var(--coral-800)]">{{ mb_substr($c['name'], 0, 1) }}</span>@endif
                    <span class="min-w-0 grow"><span class="block truncate text-sm font-semibold text-[var(--text-strong)]">{{ $c['name'] }}</span><span class="text-[13px] text-[var(--text-muted)]">{{ $o->money($c['total']) }}</span></span>
                    <span class="text-sm font-bold tabular-nums text-[var(--text-strong)]">{{ $c['share'] }}%</span>
                </li>
            @empty
                <li class="text-sm text-[var(--text-muted)]">{{ __('No sales in this period.') }}</li>
            @endforelse
        </ul>
    </section>

    {{-- Recent orders --}}
    <section class="c-card col-span-12 xl:col-span-9" aria-labelledby="ord-t">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 id="ord-t" class="c-title">{{ __('Recent orders') }}</h2>
            <x-coral.seg model="ordersPeriod" :current="$ordersPeriod" :label="__('Period')" :options="$periods" />
        </div>
        @if ($orders === [] && $ordersPeriod === 'daily' && $t['orders'] === 0)
            <div class="mt-4 c-tile grid justify-items-center gap-3 px-4 py-10 text-center">
                <p class="text-sm font-semibold text-[var(--text-strong)]">{{ __('No orders yet today — share your QR code') }}</p>
                @if ($qrUrl)<a href="{{ $qrUrl }}" class="c-btn c-btn-primary">{{ __('Get your QR code') }}</a>@endif
            </div>
        @else
            <div class="mt-4 overflow-x-auto rounded-[14px] border border-[var(--table-divider)] bg-[var(--card-solid)]">
                <table class="c-table">
                    <thead><tr><th>{{ __('Order #') }}</th><th>{{ __('Item(s)') }}</th><th>{{ __('Time') }}</th><th class="!text-end">{{ __('Total') }}</th><th>{{ __('Status') }}</th><th>{{ __('Channel') }}</th></tr></thead>
                    <tbody>
                        @forelse ($orders as $r)
                            <tr>
                                <td class="font-semibold text-[var(--text-strong)]">{{ $r['number'] }}</td>
                                <td class="max-w-64 truncate" title="{{ $r['items'] }}">{{ $r['items'] ?: '—' }}</td>
                                <td class="whitespace-nowrap">{{ $r['time'] }}</td>
                                <td class="text-end font-semibold">{{ $r['total'] }}</td>
                                <td><span class="c-chip c-chip-square {{ $orderChip($r['status']) }}">{{ __(ucfirst(str_replace('_', ' ', $r['status']->value))) }}</span></td>
                                <td>{{ $r['channel'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="!h-24 text-center text-[var(--text-muted)]">{{ __('No orders in this period.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{-- Staff --}}
    <section class="c-card col-span-12 sm:col-span-6 xl:col-span-3" aria-labelledby="staff-t">
        <h2 id="staff-t" class="c-title">{{ __('Staff on duty') }}</h2>
        <p class="c-label">{{ __('Orders handled today') }}</p>
        <ul class="mt-4 grid grid-cols-[minmax(0,1fr)] gap-2">
            @forelse ($staff as $s)
                <li class="c-tile flex items-center gap-3 p-2.5">
                    <span class="relative grid size-10 shrink-0 place-items-center rounded-full bg-[var(--coral-100)] text-sm font-bold text-[var(--coral-800)]">{{ collect(explode(' ', $s['name']))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}
                        @if ($s['orders'] > 0)<span class="absolute -bottom-0.5 -end-0.5 size-3 rounded-full border-2 border-[var(--card-solid)] bg-green-600" title="{{ __('Active today') }}"></span>@endif</span>
                    <span class="min-w-0 grow"><span class="block truncate text-sm font-semibold text-[var(--text-strong)]">{{ $s['name'] }}</span><span class="text-[13px] text-[var(--text-muted)]">{{ $s['role'] }}</span></span>
                    <span class="text-sm font-bold tabular-nums text-[var(--text-strong)]" title="{{ __('Orders today') }}">{{ $s['orders'] }}</span>
                </li>
            @empty
                <li class="text-sm text-[var(--text-muted)]">{{ __('No staff yet.') }}</li>
            @endforelse
        </ul>
    </section>
</div>
