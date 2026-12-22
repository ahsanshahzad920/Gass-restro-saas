<x-filament-panels::page>
    @php
        $record = $this->record;
        $tabs = $this->tabs();
        $first = array_key_first($tabs);
        $money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m);
        $date = fn ($d) => $d ? $d->format('d M Y') : '—';
    @endphp

    {{-- One field: label above value, so values never run into the next label. --}}
    @php
        $field = function (string $label, $value, bool $wide = false) {
            $value = filled($value) ? e($value) : '<span class="text-gray-400">—</span>';
            $span = $wide ? 'sm:col-span-2' : '';

            return '<div class="'.$span.'"><dt class="text-xs uppercase tracking-wide text-gray-500">'.e($label).'</dt><dd class="mt-0.5 break-words">'.$value.'</dd></div>';
        };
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
                        <span class="inline-flex items-center gap-2">
                            <span class="text-gray-400">{{ __('No login linked') }}</span>
                            @if ($this->canLink())
                                <button type="button" wire:click="mountAction('linkLogin')" class="inline-flex items-center gap-1 rounded-lg border border-gray-300 px-2 py-0.5 text-xs font-semibold text-primary-600 hover:bg-gray-50 dark:border-gray-600 dark:hover:bg-gray-800">
                                    <x-ui.icon name="link" class="size-3" />{{ __('Link login') }}
                                </button>
                            @endif
                        </span>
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
        <div class="flex flex-nowrap gap-1 overflow-x-auto border-b border-gray-200 dark:border-gray-700">
            @foreach ($tabs as $key => $label)
                <button type="button" x-on:click="tab = @js($key)"
                    :class="tab === @js($key) ? 'border-primary-600 text-primary-600' : 'border-transparent text-gray-500 hover:text-gray-700'"
                    class="-mb-px shrink-0 whitespace-nowrap border-b-2 px-3 py-2 text-sm font-medium">{{ $label }}</button>
            @endforeach
        </div>

        <div class="py-4 text-sm">
            {{-- Overview --}}
            <dl x-show="tab === 'overview'" class="grid grid-cols-1 gap-x-8 gap-y-3 sm:grid-cols-2">
                {!! $field(__('Email'), $record->email) !!}
                {!! $field(__('Phone'), $record->phone) !!}
                {!! $field(__('Date of birth'), $date($record->date_of_birth)) !!}
                {!! $field(__('Gender'), $record->gender ? __(ucfirst($record->gender)) : null) !!}
                {!! $field(__('Marital status'), $record->marital_status ? __(ucfirst($record->marital_status)) : null) !!}
                {!! $field(__('Emergency contact'), $record->emergency_contact) !!}
                {!! $field(__('Present address'), $record->present_address, true) !!}
                {!! $field(__('Permanent address'), $record->permanent_address, true) !!}
                @if ($record->notes){!! $field(__('Notes'), $record->notes, true) !!}@endif
            </dl>

            {{-- Employment --}}
            <dl x-show="tab === 'employment'" class="grid grid-cols-1 gap-x-8 gap-y-3 sm:grid-cols-2" style="display:none">
                {!! $field(__('Department'), $record->department?->name) !!}
                {!! $field(__('Designation'), $record->designation?->name) !!}
                {!! $field(__('Reports to'), $record->manager?->name) !!}
                {!! $field(__('Employment type'), \Illuminate\Support\Str::of((string) $record->employment_type)->replace('_', ' ')->ucfirst()) !!}
                {!! $field(__('Hire date'), $date($record->hire_date)) !!}
                {!! $field(__('Branch'), $record->branch?->name) !!}
                @if ($record->termination_date)
                    {!! $field(__('Termination date'), $date($record->termination_date)) !!}
                    {!! $field(__('Termination reason'), $record->termination_reason) !!}
                @endif
            </dl>

            {{-- Bank & ID (this tab only shows when the viewer may see it) --}}
            @if (isset($tabs['bank']))
                <dl x-show="tab === 'bank'" class="grid grid-cols-1 gap-x-8 gap-y-3 sm:grid-cols-2" style="display:none">
                    {!! $field(__('ID number'), $record->id_number) !!}
                    {!! $field(__('Bank'), $record->bank_name) !!}
                    {!! $field(__('Bank branch'), $record->bank_branch) !!}
                    {!! $field(__('Account name'), $record->account_name) !!}
                    {!! $field(__('Account no. / IBAN'), $record->account_number) !!}
                    {!! $field(__('SWIFT / BIC'), $record->swift) !!}
                </dl>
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
