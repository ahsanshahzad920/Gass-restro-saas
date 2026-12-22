<x-filament-panels::page>
    @php
        $record = $this->record;
        $tabs = $this->tabs();
        $first = array_key_first($tabs);
        $money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m);
        $date = fn ($d) => $d ? $d->format('d M Y') : '—';
        $row = 'flex justify-between gap-4 border-b border-gray-100 py-1.5 dark:border-gray-800';
        $th = 'px-3 py-2 text-start text-xs font-semibold uppercase tracking-wide text-gray-500';
        $td = 'px-3 py-2 text-sm';
    @endphp

    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-900">
        <div class="flex items-center gap-4">
            <div class="grid size-14 place-items-center rounded-full bg-primary-50 text-xl font-bold text-primary-600 dark:bg-primary-500/10">
                {{ \Illuminate\Support\Str::of($record->name)->explode(' ')->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}
            </div>
            <div>
                <p class="text-xl font-bold">{{ $record->name }} <span class="text-sm font-normal text-gray-500">{{ $record->code }}</span></p>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ $record->designation?->name ?? '—' }} · {{ $record->department?->name ?? '—' }} · {{ $record->branch?->name ?? '—' }}
                </p>
                <p class="mt-1 text-sm">
                    @if ($record->user)
                        <span class="inline-flex items-center gap-1 text-success"><span class="size-2 rounded-full bg-success"></span>{{ __('Linked to :email', ['email' => $record->user->email]) }}</span>
                    @else
                        <span class="text-gray-400">{{ __('No login linked') }}</span>
                    @endif
                </p>
            </div>
        </div>
        <div>
            @if ($record->termination_date)
                <span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300">{{ __('Left :date', ['date' => $date($record->termination_date)]) }}</span>
            @elseif ($record->is_active)
                <span class="rounded-full bg-success/10 px-3 py-1 text-xs font-semibold text-success">{{ __('Active') }}</span>
            @else
                <span class="rounded-full bg-danger/10 px-3 py-1 text-xs font-semibold text-danger">{{ __('Inactive') }}</span>
            @endif
        </div>
    </div>

    {{-- Tabs --}}
    <div x-data="{ tab: @js($first) }" class="mt-4">
        <div class="flex flex-wrap gap-1 border-b border-gray-200 dark:border-gray-700">
            @foreach ($tabs as $key => $label)
                <button type="button" x-on:click="tab = @js($key)"
                    :class="tab === @js($key) ? 'border-primary-600 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    class="-mb-px border-b-2 px-3 py-2 text-sm font-medium">{{ $label }}</button>
            @endforeach
        </div>

        <div class="py-4 text-sm">
            {{-- Overview --}}
            <div x-show="tab === 'overview'" class="grid gap-x-8 gap-y-1 sm:grid-cols-2">
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Email') }}</span><span>{{ $record->email ?: '—' }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Phone') }}</span><span>{{ $record->phone ?: '—' }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Date of birth') }}</span><span>{{ $date($record->date_of_birth) }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Gender') }}</span><span>{{ $record->gender ? __(ucfirst($record->gender)) : '—' }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Marital status') }}</span><span>{{ $record->marital_status ? __(ucfirst($record->marital_status)) : '—' }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Emergency contact') }}</span><span>{{ $record->emergency_contact ?: '—' }}</span></div>
                <div class="{{ $row }} sm:col-span-2"><span class="text-gray-500">{{ __('Present address') }}</span><span class="text-end">{{ $record->present_address ?: '—' }}</span></div>
                <div class="{{ $row }} sm:col-span-2"><span class="text-gray-500">{{ __('Permanent address') }}</span><span class="text-end">{{ $record->permanent_address ?: '—' }}</span></div>
                @if ($record->notes)<div class="{{ $row }} sm:col-span-2"><span class="text-gray-500">{{ __('Notes') }}</span><span class="text-end">{{ $record->notes }}</span></div>@endif
            </div>

            {{-- Employment --}}
            <div x-show="tab === 'employment'" class="grid gap-x-8 gap-y-1 sm:grid-cols-2" style="display:none">
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Department') }}</span><span>{{ $record->department?->name ?? '—' }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Designation') }}</span><span>{{ $record->designation?->name ?? '—' }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Reports to') }}</span><span>{{ $record->manager?->name ?? '—' }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Employment type') }}</span><span>{{ \Illuminate\Support\Str::of((string) $record->employment_type)->replace('_', ' ')->ucfirst() }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Hire date') }}</span><span>{{ $date($record->hire_date) }}</span></div>
                <div class="{{ $row }}"><span class="text-gray-500">{{ __('Branch') }}</span><span>{{ $record->branch?->name ?? '—' }}</span></div>
                @if ($record->termination_date)
                    <div class="{{ $row }}"><span class="text-gray-500">{{ __('Termination date') }}</span><span>{{ $date($record->termination_date) }}</span></div>
                    <div class="{{ $row }}"><span class="text-gray-500">{{ __('Termination reason') }}</span><span>{{ $record->termination_reason ?: '—' }}</span></div>
                @endif
            </div>

            {{-- Bank & ID (masked unless permitted; this tab only shows when the viewer may see it) --}}
            @if (isset($tabs['bank']))
                <div x-show="tab === 'bank'" class="grid gap-x-8 gap-y-1 sm:grid-cols-2" style="display:none">
                    <div class="{{ $row }}"><span class="text-gray-500">{{ __('ID number') }}</span><span>{{ $record->id_number ?: '—' }}</span></div>
                    <div class="{{ $row }}"><span class="text-gray-500">{{ __('Bank') }}</span><span>{{ $record->bank_name ?: '—' }}</span></div>
                    <div class="{{ $row }}"><span class="text-gray-500">{{ __('Bank branch') }}</span><span>{{ $record->bank_branch ?: '—' }}</span></div>
                    <div class="{{ $row }}"><span class="text-gray-500">{{ __('Account name') }}</span><span>{{ $record->account_name ?: '—' }}</span></div>
                    <div class="{{ $row }}"><span class="text-gray-500">{{ __('Account no. / IBAN') }}</span><span>{{ $record->account_number ?: '—' }}</span></div>
                    <div class="{{ $row }}"><span class="text-gray-500">{{ __('SWIFT / BIC') }}</span><span>{{ $record->swift ?: '—' }}</span></div>
                </div>
            @endif

            {{-- Documents --}}
            @if (isset($tabs['documents']))
                <div x-show="tab === 'documents'" style="display:none">
                    @include('filament.restaurant.hr.partials.table', ['head' => [__('Type'), __('Title'), __('Expires')], 'rows' => $record->documents()->with('documentType')->get()->map(fn ($d) => [$d->documentType?->name ?? '—', $d->name, $date($d->expiry_date)]), 'empty' => __('No documents.')])
                </div>
            @endif

            {{-- Salary --}}
            @if (isset($tabs['salary']))
                <div x-show="tab === 'salary'" style="display:none">
                    @include('filament.restaurant.hr.partials.table', ['head' => [__('Structure'), __('Base'), __('Type'), __('From'), __('To')], 'rows' => $this->salaryProfiles()->map(fn ($p) => [$p->structure?->name ?? '—', $money($p->base_salary_minor), __(ucfirst((string) $p->pay_type)), $date($p->effective_from), $date($p->effective_to)]), 'empty' => __('No salary profiles.')])
                </div>
            @endif

            {{-- Shifts --}}
            @if (isset($tabs['shifts']))
                <div x-show="tab === 'shifts'" style="display:none">
                    @include('filament.restaurant.hr.partials.table', ['head' => [__('Shift'), __('Weekdays'), __('From'), __('To')], 'rows' => $this->shiftAssignments()->map(fn ($a) => [$a->shift?->name ?? '—', collect($a->weekdays ?? [])->map(fn ($d) => \Carbon\CarbonImmutable::now()->startOfWeek()->addDays((int) $d - 1)->isoFormat('dd'))->implode(' '), $date($a->effective_from), $date($a->effective_to)]), 'empty' => __('No shift assignments.')])
                </div>
            @endif

            {{-- Attendance --}}
            @if (isset($tabs['attendance']))
                <div x-show="tab === 'attendance'" style="display:none">
                    @include('filament.restaurant.hr.partials.table', ['head' => [__('Date'), __('Status'), __('Worked'), __('Late'), __('Overtime')], 'rows' => $this->attendances()->map(fn ($a) => [$date($a->work_date), __(ucfirst(str_replace('_', ' ', (string) $a->status))), number_format($a->worked_minutes / 60, 1).'h', $a->late_minutes.'m', $a->overtime_minutes.'m']), 'empty' => __('No attendance yet.')])
                </div>
            @endif

            {{-- Overtime --}}
            @if (isset($tabs['overtime']))
                <div x-show="tab === 'overtime'" style="display:none">
                    @include('filament.restaurant.hr.partials.table', ['head' => [__('Date'), __('Requested'), __('Approved'), __('Status')], 'rows' => $this->overtimeRequests()->map(fn ($o) => [$date($o->work_date), $o->requested_minutes.'m', $o->approved_minutes !== null ? $o->approved_minutes.'m' : '—', __(ucfirst((string) $o->status))]), 'empty' => __('No overtime requests.')])
                </div>
            @endif

            {{-- Leave requests --}}
            @if (isset($tabs['leave']))
                <div x-show="tab === 'leave'" style="display:none">
                    @include('filament.restaurant.hr.partials.table', ['head' => [__('Type'), __('From'), __('To'), __('Days'), __('Status')], 'rows' => $this->leaveRequests()->map(fn ($l) => [$l->leaveType?->name ?? '—', $date($l->start_date), $date($l->end_date), rtrim(rtrim((string) $l->effective_days, '0'), '.'), __(ucfirst((string) $l->status))]), 'empty' => __('No leave requests.')])
                </div>
                <div x-show="tab === 'balances'" style="display:none">
                    @include('filament.restaurant.hr.partials.table', ['head' => [__('Type'), __('Year'), __('Balance (days)')], 'rows' => $this->leaveBalances()->map(fn ($b) => [$b->leaveType?->name ?? '—', $b->year, rtrim(rtrim((string) $b->balance_days, '0'), '.')]), 'empty' => __('No balances.')])
                </div>
                <div x-show="tab === 'transactions'" style="display:none">
                    @include('filament.restaurant.hr.partials.table', ['head' => [__('Type'), __('Change'), __('Days'), __('Note'), __('When')], 'rows' => $this->balanceTransactions()->map(fn ($t) => [$t->balance?->leaveType?->name ?? '—', __(ucfirst((string) $t->type)), rtrim(rtrim((string) $t->days, '0'), '.'), $t->note ?? '—', $t->created_at?->format('d M Y')]), 'empty' => __('No balance transactions.')])
                </div>
            @endif

            {{-- Payslips --}}
            @if (isset($tabs['payslips']))
                <div x-show="tab === 'payslips'" style="display:none">
                    @include('filament.restaurant.hr.partials.table', ['head' => [__('Period'), __('Gross'), __('Net'), __('Status')], 'rows' => $this->payslips()->map(fn ($p) => [$p->run?->period?->name ?? '—', $money($p->gross_minor), $money($p->net_minor), __(ucfirst((string) $p->status))]), 'empty' => __('No payslips.')])
                </div>
            @endif

            {{-- Activity --}}
            <div x-show="tab === 'activity'" style="display:none">
                @include('filament.restaurant.hr.partials.table', ['head' => [__('When'), __('Who'), __('What')], 'rows' => $this->activity()->map(fn ($a) => [$a->created_at?->format('d M Y H:i'), $a->causer?->name ?? '—', $a->description]), 'empty' => __('No activity yet.')])
            </div>
        </div>
    </div>
</x-filament-panels::page>
