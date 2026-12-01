{{-- Uses the Reservations module and its settings (branch, time slots, party size). --}}
@php
    $branches = \App\Models\Branch::query()->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']);
    $rules = app(\App\Support\Settings\TenantSettings::class);
    $first = $branches->first();
    $maxParty = $first ? (int) $rules->get('reservations.max_party', $first) : 12;
    $slot = $first ? (int) $rules->get('reservations.slot_minutes', $first) : 15;
@endphp
@if (session('reserved'))
    <p class="mt-6 rounded-lg bg-[var(--color-primary-soft)] p-4 text-[var(--color-on-primary-soft)]" role="status">{{ session('reserved') }}</p>
@endif
<form method="post" action="{{ route('tenant.site.reservations.store') }}" class="mt-6 grid gap-4 sm:grid-cols-2">
    <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
    @if ($branches->count() > 1)
        <label class="grid gap-1 sm:col-span-2"><span class="font-medium">{{ __('Branch') }}</span>
            <select name="branch_id" class="ws-input" required>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id') == $b->id)>{{ $b->name }}</option>@endforeach</select></label>
    @else
        <input type="hidden" name="branch_id" value="{{ $first?->id }}">
    @endif
    <label class="grid gap-1"><span class="font-medium">{{ __('Date') }}</span><input type="date" name="date" value="{{ old('date', now()->toDateString()) }}" min="{{ now()->toDateString() }}" class="ws-input" required></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Time') }}</span><input type="time" name="time" value="{{ old('time', '19:00') }}" step="{{ $slot * 60 }}" class="ws-input" required></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Guests') }}</span><input type="number" name="party_size" value="{{ old('party_size', 2) }}" min="1" max="{{ $maxParty }}" class="ws-input" required></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Name') }}</span><input type="text" name="name" value="{{ old('name', auth('customer')->user()?->name) }}" autocomplete="name" maxlength="120" class="ws-input" required></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Phone') }}</span><input type="tel" name="phone" value="{{ old('phone', auth('customer')->user()?->phone) }}" autocomplete="tel" maxlength="32" class="ws-input" required></label>
    <label class="grid gap-1"><span class="font-medium">{{ __('Email') }}</span><input type="email" name="email" value="{{ old('email', auth('customer')->user()?->email) }}" autocomplete="email" maxlength="160" class="ws-input"></label>
    <label class="grid gap-1 sm:col-span-2"><span class="font-medium">{{ __('Notes') }}</span><textarea name="notes" rows="2" maxlength="500" class="ws-input">{{ old('notes') }}</textarea></label>
    @if ($errors->any())
        <ul class="sm:col-span-2 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif
    <button type="submit" class="ws-btn ws-btn-solid sm:col-span-2">{{ __('Book a table') }}</button>
</form>
