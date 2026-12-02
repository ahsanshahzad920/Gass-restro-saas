{{-- Platform overview ("Soft Coral"). All numbers come from PlatformOverview; nothing is invented. --}}
@php
    $o = $this->overview();
    $k = $o->kpis();
    $rev = $o->revenue($revenueView);
    $mix = $o->mix();
    $plans = $o->topPlans();
    $comp = $o->complimentary();
    $rows = $o->table($tableView);
    $team = $o->team();
    $alerts = $this->alerts();
    $chip = fn (string $s): string => match ($s) {
        'paid', 'active' => 'c-chip-pos',
        'failed', 'canceled', 'expired', 'past_due' => 'c-chip-neg',
        'trialing', 'pending', 'incomplete' => 'c-chip-info',
        'partially_refunded' => 'c-chip-active',
        default => 'c-chip-neutral',
    };
    $statusText = fn (string $s): string => $s === 'none' ? __('No plan') : __(ucfirst(str_replace('_', ' ', $s)));
    $canFinance = auth()->user()?->canPlatform('payments.view_any') ?? false;
    $short = fn (string $n): string => \App\Support\Dashboard\PlatformOverview::shortPlan($n);
@endphp
<x-filament-panels::page>
    @if ($alerts)
        <details class="rounded-[14px] border border-amber-200 bg-[#fff8eb] text-[#7a4300] dark:border-amber-900 dark:bg-[#3a2a12] dark:text-[#fcd38a]" open>
            <summary class="flex cursor-pointer items-center gap-2 px-4 py-3 text-sm font-semibold">
                <x-filament::icon icon="lucide-triangle-alert" class="size-4" />{{ trans_choice(':n thing needs attention|:n things need attention', count($alerts), ['n' => count($alerts)]) }}
            </summary>
            <ul class="grid gap-1 px-4 pb-3 text-sm">
                @foreach ($alerts as $a)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-amber-200/70 pt-2 dark:border-amber-900">
                        <span class="min-w-0 grow">{{ $a['text'] }}</span>
                        <a href="{{ $a['url'] }}" class="font-semibold underline">{{ $a['action'] }}</a>
                        @if ($a['dismissable'])<button type="button" wire:click="dismissAlert('{{ $a['key'] }}')" class="c-icon-btn !size-7" aria-label="{{ __('Hide for a day') }}" title="{{ __('Hide for a day') }}"><x-filament::icon icon="lucide-x" class="size-4" /></button>@endif
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
    @if (! $demo && $this::onlyDemoData())
        <p role="status" class="c-tile px-4 py-3 text-sm text-[var(--text)]">{{ __('All current restaurants are demo data. Turn on Include demo data to see sample numbers.') }}</p>
    @endif

    <div class="c-grid">
        @if ($canFinance)
            <x-coral.kpi class="col-span-12 sm:col-span-6 xl:col-span-3" :label="__('MRR (:c)', ['c' => $o->currency])" :value="$o->money($k['mrr'])" icon="lucide-repeat"
                :menu="[__('View report') => url('admin/reports'), __('Export') => url('admin/reports')]" />
        @endif
        <x-coral.kpi class="col-span-12 sm:col-span-6 xl:col-span-3" :label="__('Paying restaurants')" :value="number_format($k['paying'])" icon="lucide-store"
            :sub="$comp > 0 ? __('+ :n complimentary', ['n' => $comp]) : null" :menu="[__('View restaurants') => url('admin/tenants')]" />
        <x-coral.kpi class="col-span-12 sm:col-span-6 xl:col-span-3" :label="__('Trials')" :value="number_format($k['trials'])" icon="lucide-hourglass"
            :sub="__(':n ending in 7d', ['n' => $k['trialsEnding']])" :menu="[__('View trials') => url('admin/tenants').'?'.http_build_query(['tableFilters' => ['billing' => ['value' => 'trialing']]])]" />
        @if ($canFinance)
            <x-coral.kpi class="col-span-12 sm:col-span-6 xl:col-span-3" :label="__('Failed payments')" :value="number_format($k['failed'])" icon="lucide-circle-alert"
                :sub="__('Churn 30d: :p%', ['p' => $k['churn']])" :menu="[__('View past due') => url('admin/subscriptions').'?'.http_build_query(['tableFilters' => ['status' => ['values' => ['past_due']]]])]" />
        @else
            <x-coral.kpi class="col-span-12 sm:col-span-6 xl:col-span-3" :label="__('Churn (30 days)')" :value="$k['churn'].'%'" icon="lucide-trending-down" />
        @endif

        @if ($canFinance)
            {{-- Revenue bars --}}
            <section class="c-card col-span-12 xl:col-span-6" aria-labelledby="rev-t">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="rev-t" class="c-title">{{ __('Revenue') }}</h2>
                        <p class="mt-1 flex flex-wrap items-baseline gap-2"><span class="c-value">{{ $o->money($rev['current']) }}</span>
                            @php($d = \App\Support\Dashboard\PlatformOverview::delta($rev['current'], $rev['previous']))
                            @if ($d !== null)<span @class(['c-chip', 'c-chip-pos' => $d >= 0, 'c-chip-neg' => $d < 0])>{{ $d >= 0 ? '↑' : '↓' }} {{ number_format(abs($d), 1) }}%</span>@endif
                            <span class="text-[13px] text-[var(--text-muted)]">{{ $revenueView === 'yearly' ? __('this year') : __('this month') }}</span></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if (count($this->currencies()) > 1)<x-coral.seg model="currency" :current="$currency" :label="__('Currency')" :options="array_combine($this->currencies(), $this->currencies())" />@endif
                        <x-coral.seg model="revenueView" :current="$revenueView" :label="__('Period')" :options="['monthly' => __('Monthly'), 'yearly' => __('Yearly')]" />
                        <button type="button" role="switch" aria-checked="{{ $demo ? 'true' : 'false' }}" wire:click="$toggle('demo')" class="flex items-center gap-2 rounded-full px-2 py-1 text-[13px] font-medium text-[var(--text-muted)] hover:bg-[var(--card-tint)]">
                            <span @class(['relative inline-flex h-5 w-9 shrink-0 rounded-full transition-colors', 'bg-[var(--coral-600)]' => $demo, 'bg-[#e7ddd8]' => ! $demo])><span @class(['absolute top-0.5 size-4 rounded-full bg-white shadow transition-all', 'start-[1.125rem]' => $demo, 'start-0.5' => ! $demo])></span></span>{{ __('Demo data') }}
                        </button>
                    </div>
                </div>
                <x-coral.bars class="mt-5" :labels="$rev['labels']" :values="$rev['values']" :format="fn ($v) => $o->short($v)" :empty="__('No paid revenue in this period')" />
            </section>
        @endif

        {{-- Top plans --}}
        <section class="c-card col-span-12 sm:col-span-6 xl:col-span-3" aria-labelledby="plans-t">
            <h2 id="plans-t" class="c-title">{{ __('Top plans') }}</h2>
            <ul class="mt-4 grid grid-cols-[minmax(0,1fr)] gap-2">
                @forelse ($plans as $p)
                    <li><a href="{{ url('admin/tenants').'?'.http_build_query(['tableSearch' => $p['name']]) }}" class="c-tile flex items-center gap-3 p-2.5" title="{{ $p['name'] }}">
                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-[var(--coral-100)] font-bold text-[var(--coral-800)]">{{ mb_substr($p['name'], 0, 1) }}</span>
                        <span class="min-w-0 grow"><span class="block truncate text-sm font-semibold text-[var(--text-strong)]">{{ $short($p['name']) }}</span>
                            <span class="text-[13px] text-[var(--text-muted)]">{{ trans_choice(':n restaurant|:n restaurants', $p['count'], ['n' => $p['count']]) }}</span></span>
                        <span class="text-sm font-bold tabular-nums text-[var(--text-strong)]" title="{{ __('Share of MRR') }}">{{ $p['share'] }}%</span>
                    </a></li>
                @empty
                    <li class="text-sm text-[var(--text-muted)]">{{ __('No paid plans yet.') }}</li>
                @endforelse
            </ul>
            @if ($comp > 0)<p class="mt-3 text-[13px] text-[var(--text-muted)]">{{ __('Complimentary: :n', ['n' => $comp]) }}</p>@endif
        </section>

        @if ($canFinance)
            {{-- Revenue mix ring --}}
            <section class="c-card col-span-12 flex flex-col gap-4 sm:col-span-6 xl:col-span-3" aria-labelledby="mix-t">
                <div class="flex items-center justify-between gap-2"><h2 id="mix-t" class="c-title">{{ __('Revenue mix') }}</h2><span class="c-label">{{ now()->year }}</span></div>
                <dl class="grid grid-cols-3 gap-2 text-center">
                    <div class="c-tile p-2"><dt class="text-[11px] text-[var(--text-muted)]">{{ __('Invoices paid') }}</dt><dd class="font-bold tabular-nums text-[var(--text-strong)]">{{ number_format($mix['invoices']) }}</dd></div>
                    <div class="c-tile p-2"><dt class="text-[11px] text-[var(--text-muted)]">{{ __('ARPA') }}</dt><dd class="font-bold tabular-nums text-[var(--text-strong)]">{{ $o->short($mix['arpa']) }}</dd></div>
                    <div class="c-tile p-2"><dt class="text-[11px] text-[var(--text-muted)]">{{ __('Failed') }}</dt><dd class="font-bold tabular-nums {{ $mix['failed'] > 0 ? 'text-[var(--chip-neg-fg)]' : 'text-[var(--text-strong)]' }}">{{ $mix['failed'] }}</dd></div>
                </dl>
                <x-coral.ring :parts="$mix['parts']" :value="$o->short($mix['total'])" :caption="__('Net revenue')" :format="fn ($v) => $o->money((int) $v)" />
                <a href="{{ url('admin/reports') }}" class="c-btn c-btn-outline mt-auto w-full">{{ __('View report') }}</a>
            </section>
        @endif

        {{-- Table card --}}
        <section class="c-card col-span-12 xl:col-span-9" aria-labelledby="tbl-t">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="tbl-t" class="c-title">{{ ['payments' => __('Recent payments'), 'signups' => __('Latest sign-ups'), 'past_due' => __('Past due')][$tableView] ?? '' }}</h2>
                <x-coral.seg model="tableView" :current="$tableView" :label="__('Show')" :options="array_filter(['payments' => $canFinance ? __('Payments') : null, 'signups' => __('Sign-ups'), 'past_due' => __('Past due')])" />
            </div>
            <div class="mt-4 overflow-x-auto rounded-[14px] border border-[var(--table-divider)] bg-[var(--card-solid)]">
                <table class="c-table">
                    <thead><tr><th>{{ __('Restaurant') }}</th><th>{{ $tableView === 'payments' ? __('Gateway') : __('Plan') }}</th><th class="!text-end">{{ $tableView === 'signups' ? __('Joined') : __('Amount') }}</th><th>{{ __('Status') }}</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $r)
                            <tr>
                                <td><a href="{{ $r['url'] }}" class="font-semibold text-[var(--text-strong)] hover:underline">{{ $r['a'] }}</a> <span class="block text-xs text-[var(--text-muted)]">{{ $r['b'] }}</span></td>
                                <td title="{{ $r['c'] }}">{{ $tableView === 'payments' ? $r['c'] : $short($r['c']) }}</td>
                                <td class="text-end tabular-nums">{{ $r['d'] }}</td>
                                <td><span class="c-chip c-chip-square {{ $chip($r['status']) }}">{{ $statusText($r['status']) }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="!h-24 text-center text-[var(--text-muted)]">{{ __('Nothing here yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Team --}}
        <section class="c-card col-span-12 sm:col-span-6 xl:col-span-3" aria-labelledby="team-t">
            <h2 id="team-t" class="c-title">{{ __('Team online') }}</h2>
            <ul class="mt-4 grid grid-cols-[minmax(0,1fr)] gap-2">
                @foreach ($team as $m)
                    <li class="flex items-center gap-3">
                        <span class="relative grid size-10 shrink-0 place-items-center rounded-full bg-[var(--coral-100)] text-sm font-bold text-[var(--coral-800)]">{{ collect(explode(' ', $m['name']))->map(fn ($w) => mb_substr($w, 0, 1))->take(2)->implode('') }}
                            @if ($m['online'])<span class="absolute -bottom-0.5 -end-0.5 size-3 rounded-full border-2 border-[var(--card-solid)] bg-green-600" title="{{ __('Online') }}"></span>@endif</span>
                        <span class="min-w-0 grow"><span class="block truncate text-sm font-semibold text-[var(--text-strong)]">{{ $m['name'] }}</span><span class="block truncate text-[13px] text-[var(--text-muted)]">{{ $m['role'] }}</span></span>
                        <span class="shrink-0 text-xs text-[var(--text-muted)]">{{ $m['online'] ? __('Online') : $m['seen'] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-filament-panels::page>
