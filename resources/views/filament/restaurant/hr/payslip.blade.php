@php($money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m))
<div class="grid gap-4 text-sm">
    <div class="flex items-center justify-between border-b border-line pb-2">
        <div>
            <p class="text-base font-bold">{{ tenant()?->name }}</p>
            <p class="text-ink-soft">{{ __('Payslip') }} · {{ $payslip->run?->period?->name }}</p>
        </div>
        <div class="text-end">
            <p class="font-bold">{{ $payslip->employee?->name }}</p>
            <p class="text-ink-soft">{{ $payslip->employee?->code }}</p>
        </div>
    </div>

    <section class="grid gap-1">
        <h3 class="font-bold">{{ __('Earnings') }}</h3>
        @foreach ($payslip->lines->where('kind', 'earning') as $line)
            <div class="flex justify-between"><span>{{ $line->label }}</span><span class="tabular-nums">{{ $money($line->amount_minor) }}</span></div>
        @endforeach
    </section>

    <section class="grid gap-1">
        <h3 class="font-bold">{{ __('Deductions') }}</h3>
        @foreach ($payslip->lines->where('kind', 'deduction') as $line)
            <div class="flex justify-between"><span>{{ $line->label }}</span><span class="tabular-nums">−{{ $money($line->amount_minor) }}</span></div>
        @endforeach
    </section>

    <dl class="grid grid-cols-2 gap-y-1 border-t border-line pt-2">
        <dt>{{ __('Gross') }}</dt><dd class="text-end tabular-nums">{{ $money($payslip->gross_minor) }}</dd>
        <dt>{{ __('Taxable') }}</dt><dd class="text-end tabular-nums">{{ $money($payslip->taxable_minor) }}</dd>
        <dt>{{ __('Tax') }}</dt><dd class="text-end tabular-nums">{{ $money($payslip->tax_minor) }}</dd>
        <dt>{{ __('Social security') }}</dt><dd class="text-end tabular-nums">{{ $money($payslip->ss_employee_minor) }}</dd>
        <dt class="font-bold">{{ __('Net pay') }}</dt><dd class="text-end font-bold tabular-nums">{{ $money($payslip->net_minor) }}</dd>
        <dt class="text-ink-soft">{{ __('Employer cost') }}</dt><dd class="text-end tabular-nums text-ink-soft">{{ $money($payslip->employer_cost_minor) }}</dd>
    </dl>
    <p class="text-xs text-ink-soft">{{ __('Payroll figures must be verified against local law.') }}</p>
</div>
