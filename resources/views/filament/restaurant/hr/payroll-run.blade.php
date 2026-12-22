<x-filament-panels::page>
    @php
        $record = $this->record;
        $t = $this->totals();
        $money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m);
        $statusColors = ['paid' => 'text-success', 'locked' => 'text-warning', 'approved' => 'text-primary-600', 'cancelled' => 'text-danger'];
    @endphp

    {{-- Summary --}}
    <div class="rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-lg font-bold">{{ $record->period?->name ?? __('Payroll run') }}</p>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $record->branch?->name }}{{ $record->department?->name ? ' · '.$record->department->name : '' }}</p>
            </div>
            <span class="rounded-full bg-gray-100 px-3 py-1 text-sm font-semibold dark:bg-gray-800 {{ $statusColors[$record->status] ?? 'text-gray-600' }}">
                {{ __(ucfirst((string) $record->status)) }}
            </span>
        </div>
        <dl class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-5">
            <div><dt class="text-xs uppercase tracking-wide text-gray-500">{{ __('Payslips') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $t['count'] }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-gray-500">{{ __('Gross') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $money($t['gross']) }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-gray-500">{{ __('Deductions') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $money($t['deductions']) }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-gray-500">{{ __('Net') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $money($t['net']) }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-gray-500">{{ __('Employer cost') }}</dt><dd class="text-lg font-bold tabular-nums">{{ $money($t['employer']) }}</dd></div>
        </dl>
    </div>

    {{-- Payslips --}}
    <div class="mt-4">
        <h2 class="mb-2 font-bold">{{ __('Payslips') }}</h2>
        @include('filament.restaurant.hr.partials.table', [
            'head' => [__('Employee'), __('Gross'), __('Deductions'), __('Net'), __('Employer cost'), __('Status')],
            'rows' => $this->payslips()->map(fn ($p) => [
                $p->employee?->name ?? '—',
                $money($p->gross_minor),
                $money($p->tax_minor + $p->ss_employee_minor + $p->deductions_minor),
                $money($p->net_minor),
                $money($p->employer_cost_minor),
                __(ucfirst((string) $p->status)),
            ]),
            'empty' => __('No payslips yet — use Recalculate to generate them.'),
        ])
    </div>

    {{-- State history --}}
    <div class="mt-4">
        <h2 class="mb-2 font-bold">{{ __('History') }}</h2>
        @include('filament.restaurant.hr.partials.table', [
            'head' => [__('When'), __('Who'), __('From'), __('To'), __('Reason')],
            'rows' => $this->history()->map(fn ($h) => [
                $h->created_at?->format('d M Y H:i'),
                $h->user?->name ?? '—',
                __(ucfirst((string) $h->from_state)),
                __(ucfirst((string) $h->to_state)),
                $h->reason ?? '—',
            ]),
            'empty' => __('No state changes yet.'),
        ])
    </div>
</x-filament-panels::page>
