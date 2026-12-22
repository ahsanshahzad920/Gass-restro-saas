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
    @php($payslips = $this->payslips())
    <div class="mt-4" x-data="{ open: null }">
        <h2 class="mb-2 font-bold">{{ __('Payslips') }}</h2>
        <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-800/50">
                    <tr>
                        @foreach ([__('Employee'), __('Gross'), __('Deductions'), __('Net'), __('Employer cost'), __('Status'), ''] as $h)
                            <th class="px-3 py-2 text-start text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse ($payslips as $p)
                        <tr>
                            <td class="px-3 py-2 text-sm">{{ $p->employee?->name ?? '—' }}</td>
                            <td class="px-3 py-2 text-sm tabular-nums">{{ $money($p->gross_minor) }}</td>
                            <td class="px-3 py-2 text-sm tabular-nums">{{ $money($p->tax_minor + $p->ss_employee_minor + $p->deductions_minor) }}</td>
                            <td class="px-3 py-2 text-sm tabular-nums">{{ $money($p->net_minor) }}</td>
                            <td class="px-3 py-2 text-sm tabular-nums">{{ $money($p->employer_cost_minor) }}</td>
                            <td class="px-3 py-2 text-sm">{{ __(ucfirst((string) $p->status)) }}</td>
                            <td class="px-3 py-2 text-end text-sm">
                                <button type="button" x-on:click="open = {{ $p->id }}" class="font-medium text-primary-600 hover:underline">{{ __('View') }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-3 py-6 text-center text-sm text-gray-500">{{ __('No payslips yet — use Recalculate to generate them.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- One modal per payslip: View on screen, Print sends just the payslip to the printer. --}}
        @foreach ($payslips as $p)
            <div x-show="open === {{ $p->id }}" x-cloak style="display:none"
                class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/50 p-4"
                x-on:keydown.escape.window="open = null" x-on:click.self="open = null">
                <div class="my-8 w-full max-w-xl rounded-xl bg-white p-6 shadow-xl dark:bg-gray-900">
                    <div class="mb-3 flex justify-end gap-2 print:hidden">
                        <button type="button" x-on:click="window.print()" class="rounded-lg bg-primary-600 px-3 py-1.5 text-sm font-semibold text-white">{{ __('Print') }}</button>
                        <button type="button" x-on:click="open = null" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-semibold dark:border-gray-600">{{ __('Close') }}</button>
                    </div>
                    <div x-ref="slip{{ $p->id }}" data-print>
                        @include('filament.restaurant.hr.payslip', ['payslip' => $p])
                    </div>
                </div>
            </div>
        @endforeach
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
