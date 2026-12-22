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
                <div class="flex items-center gap-2">
                    {{ $this->requestLeaveAction }}
                    <button type="button" wire:click="clock" class="fi-btn fi-btn-size-md inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white">
                        {{ $this->clockedIn() ? __('Clock out') : __('Clock in') }}
                    </button>
                </div>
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
                    <h2 class="mb-2 font-bold">{{ __('My leave requests') }}</h2>
                    <ul class="grid gap-1 text-sm">
                        @forelse ($panels['requests'] as $r)
                            <li class="flex items-center justify-between gap-2">
                                <span>{{ $r->leaveType?->name }} · {{ $r->start_date?->format('d M') }}–{{ $r->end_date?->format('d M') }}</span>
                                <span class="flex items-center gap-2">
                                    <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ __(ucfirst((string) $r->status)) }}</span>
                                    @if (in_array($r->status, ['draft', 'submitted', 'approved'], true))
                                        <button type="button" wire:click="cancelLeave({{ $r->id }})" wire:confirm="{{ __('Cancel this leave request?') }}" class="text-xs font-semibold text-danger hover:underline">{{ __('Cancel') }}</button>
                                    @endif
                                </span>
                            </li>
                        @empty<li class="text-gray-500">{{ __('No leave requests yet.') }}</li>@endforelse
                    </ul>
                </section>

                <section class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <h2 class="mb-2 font-bold">{{ __('Recent attendance') }}</h2>
                    @php($today = $this->branchToday())
                    @php($since = $this->onShiftSince())
                    <ul class="grid gap-1 text-sm">
                        @forelse ($panels['attendance'] as $a)
                            <li class="flex items-center justify-between">
                                <span>{{ $a->work_date?->format('d M') }}</span>
                                @if ($since && $a->work_date?->toDateString() === $today)
                                    <span class="inline-flex items-center gap-1 rounded-full bg-success/10 px-2 py-0.5 text-xs font-semibold text-success">
                                        <span class="size-1.5 rounded-full bg-success"></span>{{ __('On shift since :time', ['time' => $since]) }}
                                    </span>
                                @else
                                <span class="flex items-center gap-2">
                                    <span @class([
                                        'rounded-full px-2 py-0.5 text-xs font-semibold',
                                        'bg-success/10 text-success' => $a->status === 'present',
                                        'bg-warning/10 text-warning' => in_array($a->status, ['late', 'half_day'], true),
                                        'bg-danger/10 text-danger' => $a->status === 'absent',
                                        'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' => ! in_array($a->status, ['present', 'late', 'half_day', 'absent'], true),
                                    ])>{{ \App\Models\Hr\Attendance::statusLabel($a->status) }}</span>
                                    <span class="tabular-nums text-gray-500">{{ number_format($a->worked_minutes / 60, 1) }}h</span>
                                </span>
                                @endif
                            </li>
                        @empty<li class="text-gray-500">{{ __('No attendance yet.') }}</li>@endforelse
                    </ul>
                </section>

                <section class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900" x-data="{ open: null }">
                    <h2 class="mb-2 font-bold">{{ __('My payslips') }}</h2>
                    <ul class="grid gap-1 text-sm">
                        @forelse ($panels['payslips'] as $p)
                            <li class="flex items-center justify-between gap-2">
                                <span>{{ $p->run?->period?->name }}</span>
                                <span class="flex items-center gap-3">
                                    <span class="font-semibold tabular-nums">{{ $money($p->net_minor) }}</span>
                                    <button type="button" x-on:click="open = {{ $p->id }}" class="text-xs font-semibold text-primary-600 hover:underline">{{ __('View') }}</button>
                                </span>
                            </li>
                            <div x-show="open === {{ $p->id }}" x-cloak style="display:none"
                                class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/50 p-4"
                                x-on:keydown.escape.window="open = null" x-on:click.self="open = null">
                                <div class="my-8 w-full max-w-xl rounded-xl bg-white p-6 shadow-xl dark:bg-gray-900">
                                    <div class="mb-3 flex justify-end gap-2 print:hidden">
                                        <button type="button" x-on:click="window.print()" class="rounded-lg bg-primary-600 px-3 py-1.5 text-sm font-semibold text-white">{{ __('Print') }}</button>
                                        <button type="button" x-on:click="open = null" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-semibold dark:border-gray-600">{{ __('Close') }}</button>
                                    </div>
                                    @include('filament.restaurant.hr.payslip', ['payslip' => $p->load(['lines', 'employee', 'run.period'])])
                                </div>
                            </div>
                        @empty<li class="text-gray-500">{{ __('No payslips yet.') }}</li>@endforelse
                    </ul>
                </section>
            </div>
        </div>
    @endif
</x-filament-panels::page>
