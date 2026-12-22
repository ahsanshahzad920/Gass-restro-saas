<x-filament-panels::page>
    @php($employee = $this->employee())
    @if ($employee === null)
        <p class="text-gray-500 dark:text-gray-400">{{ __('Your login is not linked to an employee record yet. Ask your manager to link it.') }}</p>
    @else
        @php($money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m))
        @php($panels = $this->panels())
        <div class="grid gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div>
                    <p class="text-lg font-bold">{{ $employee->name }} <span class="text-sm font-normal text-gray-500">{{ $employee->code }}</span></p>
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $employee->designation?->name }} · {{ $employee->branch?->name }}</p>
                </div>
                <button type="button" wire:click="clock" class="fi-btn fi-btn-size-md inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white">
                    {{ $this->clockedIn() ? __('Clock out') : __('Clock in') }}
                </button>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <section class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <h2 class="mb-2 font-bold">{{ __('My shifts') }}</h2>
                    <ul class="grid gap-1 text-sm">
                        @forelse ($panels['shifts'] as $a)
                            <li class="flex justify-between"><span>{{ $a->shift?->name }}</span><span class="text-gray-500">{{ substr((string) $a->shift?->start_time, 0, 5) }}–{{ substr((string) $a->shift?->end_time, 0, 5) }}</span></li>
                        @empty<li class="text-gray-500">{{ __('No shifts assigned.') }}</li>@endforelse
                    </ul>
                </section>

                <section class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <h2 class="mb-2 font-bold">{{ __('My leave balances') }}</h2>
                    <ul class="grid gap-1 text-sm">
                        @forelse ($panels['balances'] as $b)
                            <li class="flex justify-between"><span>{{ $b->leaveType?->name }} ({{ $b->year }})</span><span class="font-semibold tabular-nums">{{ rtrim(rtrim((string) $b->balance_days, '0'), '.') }} {{ __('days') }}</span></li>
                        @empty<li class="text-gray-500">{{ __('No balances yet.') }}</li>@endforelse
                    </ul>
                </section>

                <section class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <h2 class="mb-2 font-bold">{{ __('Recent attendance') }}</h2>
                    <ul class="grid gap-1 text-sm">
                        @forelse ($panels['attendance'] as $a)
                            <li class="flex justify-between"><span>{{ $a->work_date?->format('d M') }}</span><span class="text-gray-500">{{ __(ucfirst(str_replace('_', ' ', $a->status))) }} · {{ number_format($a->worked_minutes / 60, 1) }}h</span></li>
                        @empty<li class="text-gray-500">{{ __('No attendance yet.') }}</li>@endforelse
                    </ul>
                </section>

                <section class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <h2 class="mb-2 font-bold">{{ __('My payslips') }}</h2>
                    <ul class="grid gap-1 text-sm">
                        @forelse ($panels['payslips'] as $p)
                            <li class="flex justify-between"><span>{{ $p->run?->period?->name }}</span><span class="font-semibold tabular-nums">{{ $money($p->net_minor) }}</span></li>
                        @empty<li class="text-gray-500">{{ __('No payslips yet.') }}</li>@endforelse
                    </ul>
                </section>
            </div>
        </div>
    @endif
</x-filament-panels::page>
