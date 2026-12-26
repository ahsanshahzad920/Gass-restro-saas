{{-- Uses the Reservations module and its settings (branch, time slots, party size). --}}
@php
    $branches = \App\Models\Branch::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name', 'phone']);
    $rules = app(\App\Support\Settings\TenantSettings::class);
    $website = $website ?? app(\App\Support\Website\Website::class);
    $first = $branches->first();
    $maxParty = $first ? (int) $rules->get('reservations.max_party', $first) : 12;
    $slot = $first ? max(5, (int) $rules->get('reservations.slot_minutes', $first)) : 15;
    $phone = $website->setting('phone') ?? $first?->phone;

    // BUG-08 / BUG-11: everything is worked out in the BRANCH's timezone, and the free time field is
    // replaced with a list of real slots. A slot is offered only when the whole booking (its length
    // included) fits inside an opening-hours window; windows that run past midnight are handled.
    $min = fn (?string $t): int => ((int) substr((string) $t, 0, 2)) * 60 + (int) substr((string) $t, 3, 2);
    $buildSlots = function (\App\Models\Branch $b) use ($rules, $min): array {
        $bSlot = max(5, (int) $rules->get('reservations.slot_minutes', $b));
        $bDur = max(15, (int) $rules->get('reservations.duration', $b));
        $hours = \App\Models\OpeningHour::query()->where('branch_id', $b->id)->get(['weekday', 'opens_at', 'closes_at']);
        $out = [];
        for ($w = 1; $w <= 7; $w++) {
            $windows = []; // [open, close] in minutes from midnight of a date of weekday $w (close may exceed 1440 or be negative)
            foreach ($hours->where('weekday', $w) as $h) {
                $o = $min($h->opens_at); $c = $min($h->closes_at);
                $windows[] = [$o, $c <= $o ? $c + 1440 : $c];
            }
            $prev = $w === 1 ? 7 : $w - 1; // the day before may still be open after midnight
            foreach ($hours->where('weekday', $prev) as $h) {
                $o = $min($h->opens_at); $c = $min($h->closes_at);
                if ($c <= $o) { $windows[] = [$o - 1440, $c]; }
            }
            $times = [];
            for ($m = 0; $m < 1440; $m += $bSlot) {
                foreach ($windows as [$a, $end]) {
                    if ($m >= $a && $m + $bDur <= $end) { $times[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60); break; }
                }
            }
            $out[$w] = $times;
        }
        return $out;
    };
    $slotData = [];
    foreach ($branches as $b) { $slotData[$b->id] = $buildSlots($b); }

    $tz = $first ? \App\Support\Branches\BusinessDay::timezone($first) : config('app.timezone');
    $nowTz = \Illuminate\Support\Carbon::now($tz);
    $lead = $first ? (int) $rules->get('reservations.lead_minutes', $first) : 60;
    $earliest = $nowTz->copy()->addMinutes($lead);
    $earliestMinutes = ($earliest->hour * 60) + $earliest->minute + ($earliest->second > 0 ? 1 : 0);
    $todayDate = $nowTz->toDateString();

    $optionsFor = function (?int $bid, string $dateStr) use ($slotData, $todayDate, $earliestMinutes, $min): array {
        $w = \Illuminate\Support\Carbon::parse($dateStr)->isoWeekday();
        $list = $slotData[$bid][$w] ?? [];
        if ($dateStr === $todayDate) {
            $list = array_values(array_filter($list, fn (string $t): bool => $min($t) >= $earliestMinutes));
        }
        return $list;
    };
    $minDate = $todayDate;
    $defaultDate = $todayDate;
    $defaultTime = '';
    for ($d = 0; $d <= 8; $d++) {
        $ds = $nowTz->copy()->addDays($d)->toDateString();
        $opts = $optionsFor($first?->id, $ds);
        if ($opts !== []) { $defaultDate = $ds; $defaultTime = $opts[0]; break; }
    }
    $details = session('reserved_details');
@endphp
@if ($details)
    @php
        $calText = rawurlencode((string) __('Table for :n at :place', ['n' => $details['party_size'], 'place' => tenant()->name]));
        $calUrl = 'https://calendar.google.com/calendar/render?action=TEMPLATE&text='.$calText.'&dates='.$details['ics_start'].'/'.$details['ics_end'];
    @endphp
    <div class="mt-6 rounded-[var(--ws-radius-md)] border border-[color-mix(in_srgb,var(--color-primary)_40%,transparent)] bg-[var(--color-primary-soft)] p-5 text-[var(--color-on-primary-soft)]" role="status">
        <div class="flex items-start gap-3">
            <x-ui.icon name="check-circle" class="size-6 shrink-0 text-[var(--color-primary)]" />
            <div>
                <p class="font-semibold">{{ __('Thank you, :name — your table is requested.', ['name' => $details['name']]) }}</p>
                <p class="mt-1 text-sm opacity-90">{{ __('We will confirm it with you shortly.') }}</p>
                <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                    <dt class="font-medium">{{ __('Date') }}</dt><dd>{{ $details['date'] }}</dd>
                    <dt class="font-medium">{{ __('Time') }}</dt><dd>{{ $details['time'] }}</dd>
                    <dt class="font-medium">{{ __('Guests') }}</dt><dd>{{ $details['party_size'] }}</dd>
                </dl>
                <a href="{{ $calUrl }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium underline">
                    <x-ui.icon name="calendar-plus" class="size-4" />{{ __('Add to calendar') }}
                </a>
            </div>
        </div>
    </div>
@endif
<form method="post" action="{{ route('tenant.site.reservations.store') }}" class="mt-6 grid gap-4 sm:grid-cols-2"
    x-data="{
        branch: @js((string) ($first?->id)),
        date: @js(old('date', $defaultDate)),
        time: @js(old('time', $defaultTime)),
        slots: @js($slotData),
        today: @js($todayDate),
        earliest: @js($earliestMinutes),
        wd(d) { const p = (d || '').split('-'); if (p.length < 3) return 1; const x = new Date(+p[0], +p[1] - 1, +p[2]).getDay(); return x === 0 ? 7 : x; },
        options() { const b = this.slots[this.branch] || {}; let list = b[this.wd(this.date)] || []; if (this.date === this.today) { list = list.filter(t => { const [h, m] = t.split(':'); return (+h * 60 + +m) >= this.earliest; }); } return list; },
        fmt(t) { const [h, m] = t.split(':'); const H = +h, ap = H < 12 ? 'AM' : 'PM', h12 = ((H + 11) % 12) + 1; return h12 + ':' + m + ' ' + ap; },
        sync() { if (!this.options().includes(this.time)) { this.time = this.options()[0] || ''; } }
    }" x-init="sync()">
    <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
    @if ($branches->count() > 1)
        <label class="grid gap-1 sm:col-span-2"><span class="font-medium">{{ __('Branch') }}</span>
            <select name="branch_id" class="ws-input" required x-model="branch" x-on:change="sync()">@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select></label>
    @else
        <input type="hidden" name="branch_id" value="{{ $first?->id }}">
    @endif
    <label class="grid gap-1"><span class="font-medium">{{ __('Date') }} <span class="text-[var(--color-danger)]" aria-hidden="true">*</span></span><input type="date" name="date" x-model="date" x-on:change="sync()" min="{{ $minDate }}" class="ws-input" required></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Time') }} <span class="text-[var(--color-danger)]" aria-hidden="true">*</span></span>
        <select name="time" class="ws-input" required x-model="time">
            <template x-if="options().length === 0"><option value="">{{ __('Closed — please pick another day') }}</option></template>
            <template x-for="t in options()" :key="t"><option :value="t" x-text="fmt(t)"></option></template>
        </select></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Guests') }} <span class="text-[var(--color-danger)]" aria-hidden="true">*</span></span>
        <input type="number" name="party_size" value="{{ old('party_size', 2) }}" min="1" max="{{ $maxParty }}" class="ws-input" required inputmode="numeric">
        <span class="text-xs opacity-70">{{ $phone ? __('For groups of :n+, please call :phone.', ['n' => $maxParty + 1, 'phone' => $phone]) : __('For groups of :n+, please call us.', ['n' => $maxParty + 1]) }}</span></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Name') }} <span class="text-[var(--color-danger)]" aria-hidden="true">*</span></span><input type="text" name="name" value="{{ old('name', auth('customer')->user()?->name) }}" autocomplete="name" maxlength="120" class="ws-input" required></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Phone') }} <span class="text-[var(--color-danger)]" aria-hidden="true">*</span></span><input type="tel" name="phone" value="{{ old('phone', auth('customer')->user()?->phone) }}" autocomplete="tel" maxlength="32" class="ws-input" required></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Email') }}</span><input type="email" name="email" value="{{ old('email', auth('customer')->user()?->email) }}" autocomplete="email" maxlength="160" class="ws-input"></label>
    <label class="grid gap-1 sm:col-span-2"><span class="font-medium">{{ __('Notes') }}</span><textarea name="notes" rows="2" maxlength="500" class="ws-input">{{ old('notes') }}</textarea></label>
    @if ($errors->any())
        <ul class="sm:col-span-2 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <button type="submit" class="ws-btn ws-btn-solid sm:col-span-2">{{ __('Book a table') }}</button>
</form>
