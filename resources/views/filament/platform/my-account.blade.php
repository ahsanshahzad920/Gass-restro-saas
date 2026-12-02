<x-filament-panels::page>
    @php($me = auth()->user())
    <div class="grid gap-6 lg:grid-cols-2">
        <form wire:submit="saveProfile" class="grid gap-4 rounded-xl border bg-white p-5 dark:bg-gray-900" aria-labelledby="prof-title">
            <h2 id="prof-title" class="text-lg font-bold">{{ __('Profile') }}</h2>
            <label class="grid gap-1 text-sm font-semibold">{{ __('Name') }}<input type="text" wire:model="name" class="fi-input rounded-lg border px-3 py-2" required maxlength="120"></label>
            <p class="text-sm">{{ __('Email') }}: <strong>{{ $me->email }}</strong></p>
            <label class="grid gap-1 text-sm font-semibold">{{ __('Phone') }}<input type="tel" wire:model="phone" class="fi-input rounded-lg border px-3 py-2" maxlength="32"></label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="grid gap-1 text-sm font-semibold">{{ __('Timezone') }}<select wire:model="timezone" class="fi-input rounded-lg border px-3 py-2">@foreach (timezone_identifiers_list() as $tz)<option value="{{ $tz }}">{{ $tz }}</option>@endforeach</select></label>
                <label class="grid gap-1 text-sm font-semibold">{{ __('Language') }}<select wire:model="locale" class="fi-input rounded-lg border px-3 py-2"><option value="en">English</option><option value="ar">العربية</option><option value="ur">اردو</option></select></label>
            </div>
            @if ($this->notificationOptions())
                <fieldset class="grid gap-2"><legend class="text-sm font-semibold">{{ __('Email me about') }}</legend>
                    @foreach ($this->notificationOptions() as $key => $label)<label class="flex items-center gap-2 text-sm"><input type="checkbox" value="{{ $key }}" wire:model="notify" class="rounded">{{ $label }}</label>@endforeach
                </fieldset>
            @endif
            @error('name')<p class="text-sm text-danger-600">{{ $message }}</p>@enderror
            <div><x-filament::button type="submit">{{ __('Save profile') }}</x-filament::button></div>
        </form>

        <form wire:submit="changePassword" class="grid gap-4 rounded-xl border bg-white p-5 dark:bg-gray-900" aria-labelledby="pw-title"
            x-data="{ pw: $wire.entangle('password'), get score() { let s = 0; if (this.pw.length >= 12) s++; if (this.pw.length >= 16) s++; if (/[a-z]/.test(this.pw) && /[A-Z]/.test(this.pw)) s++; if (/\d/.test(this.pw)) s++; if (/[^A-Za-z0-9]/.test(this.pw)) s++; return s } }">
            <h2 id="pw-title" class="text-lg font-bold">{{ __('Change password') }}</h2>
            @if ($me->must_change_password)<p class="rounded-lg bg-warning-50 p-3 text-sm font-semibold text-warning-800">{{ __('An admin asked you to choose a new password.') }}</p>@endif
            <label class="grid gap-1 text-sm font-semibold">{{ __('Current password') }}<input type="password" wire:model="current" autocomplete="current-password" class="fi-input rounded-lg border px-3 py-2" required></label>
            <label class="grid gap-1 text-sm font-semibold">{{ __('New password') }}<input type="password" x-model="pw" autocomplete="new-password" class="fi-input rounded-lg border px-3 py-2" required aria-describedby="pw-meter"></label>
            <div id="pw-meter" class="grid gap-1" aria-live="polite">
                <div class="h-2 overflow-hidden rounded-full bg-gray-200"><div class="h-full transition-all" :class="score < 3 ? 'bg-danger-500' : (score < 4 ? 'bg-warning-500' : 'bg-success-600')" :style="'width:' + (score * 20) + '%'"></div></div>
                <p class="text-xs text-gray-500" x-text="score < 3 ? @js(__('Weak')) : (score < 4 ? @js(__('Fair')) : @js(__('Strong')))"></p>
            </div>
            <label class="grid gap-1 text-sm font-semibold">{{ __('Repeat new password') }}<input type="password" wire:model="password_confirmation" autocomplete="new-password" class="fi-input rounded-lg border px-3 py-2" required></label>
            @foreach (['current', 'password'] as $f)@error($f)<p class="text-sm text-danger-600">{{ $message }}</p>@enderror @endforeach
            <div><x-filament::button type="submit">{{ __('Change password') }}</x-filament::button></div>
        </form>
    </div>

    <section class="rounded-xl border bg-white p-5 dark:bg-gray-900" aria-labelledby="tfa-title">
        <h2 id="tfa-title" class="text-lg font-bold">{{ __('Two-factor authentication') }}</h2>
        <p class="mt-1 text-sm">{{ $me->two_factor_confirmed_at ? __('On since :d.', ['d' => $me->two_factor_confirmed_at->toFormattedDateString()]) : __('Not set up.') }}</p>
        <x-filament::button tag="a" :href="route('security')" color="gray" class="mt-3">{{ __('Set up, change or get new recovery codes') }}</x-filament::button>
    </section>

    <section class="rounded-xl border bg-white p-5 dark:bg-gray-900" aria-labelledby="ses-title">
        <h2 id="ses-title" class="text-lg font-bold">{{ __('Active sessions') }}</h2>
        <ul class="mt-2 divide-y text-sm">
            @foreach ($this->sessions() as $s)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <span>{{ \Illuminate\Support\Str::limit((string) $s->user_agent, 70) }} · {{ $s->ip_address }} · {{ \Carbon\CarbonImmutable::createFromTimestamp($s->last_activity)->diffForHumans() }}</span>
                    @if ($s->id === session()->getId())<span class="text-xs font-semibold text-success-700">{{ __('This device') }}</span>
                    @else<x-filament::button size="xs" color="danger" wire:click="revokeSession('{{ $s->id }}')">{{ __('Revoke') }}</x-filament::button>@endif
                </li>
            @endforeach
        </ul>
    </section>

    <section class="rounded-xl border bg-white p-5 dark:bg-gray-900" aria-labelledby="log-title">
        <h2 id="log-title" class="text-lg font-bold">{{ __('My sign-in history') }}</h2>
        <ul class="mt-2 divide-y text-sm">
            @foreach ($this->logins() as $l)
                <li class="py-1.5"><span class="text-gray-500">{{ $l->created_at->toDayDateTimeString() }}</span> · <strong @class(['text-danger-600' => in_array($l->event, ['failed', 'locked', 'two_factor_failed'], true)])>{{ str_replace('_', ' ', $l->event) }}</strong> · {{ $l->ip }} · {{ \Illuminate\Support\Str::limit((string) $l->device, 50) }}</li>
            @endforeach
        </ul>
    </section>
</x-filament-panels::page>
