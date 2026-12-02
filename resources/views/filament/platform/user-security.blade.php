{{-- Security tab of a platform user (EditUser): two-factor, lock, sessions and sign-in history. --}}
@php($u = $this->getRecord())
<div class="grid gap-6">
    <dl class="grid gap-3 sm:grid-cols-4">
        <div class="rounded-xl border p-3"><dt class="text-xs text-gray-500">{{ __('Two-factor') }}</dt><dd class="font-semibold">{{ $u->two_factor_confirmed_at ? __('On since :d', ['d' => $u->two_factor_confirmed_at->toFormattedDateString()]) : __('Not set up') }}</dd></div>
        <div class="rounded-xl border p-3"><dt class="text-xs text-gray-500">{{ __('Status') }}</dt><dd class="font-semibold">{{ __(\App\Filament\Platform\Resources\UserResource::status($u)) }}@if ($u->locked_until?->isFuture()) · {{ __('until :t', ['t' => $u->locked_until->format('H:i')]) }}@endif</dd></div>
        <div class="rounded-xl border p-3"><dt class="text-xs text-gray-500">{{ __('Last sign-in') }}</dt><dd class="font-semibold">{{ $u->last_login_at?->diffForHumans() ?? __('Never') }} {{ $u->last_login_ip }}</dd></div>
        <div class="rounded-xl border p-3"><dt class="text-xs text-gray-500">{{ __('Invite') }}</dt><dd class="font-semibold">{{ $u->invite_accepted_at ? __('Accepted') : ($u->invite_token ? __('Sent :d', ['d' => $u->invited_at?->diffForHumans()]) : '—') }}</dd></div>
    </dl>
    <p class="text-sm text-gray-500">{{ __('Use the Security menu at the top for two-factor reset, forced password reset, signing out everywhere and unlocking.') }}</p>

    <section aria-labelledby="sess-title">
        <h3 id="sess-title" class="font-semibold">{{ __('Active sessions') }}</h3>
        <ul class="mt-2 divide-y rounded-xl border text-sm">
            @forelse ($this->sessions() as $s)
                <li class="flex flex-wrap items-center justify-between gap-2 p-3">
                    <span><strong>{{ \Illuminate\Support\Str::limit((string) $s->user_agent, 70) }}</strong> · {{ $s->ip_address }} · {{ \Carbon\CarbonImmutable::createFromTimestamp($s->last_activity)->diffForHumans() }}</span>
                    @if (auth()->user()?->canPlatform('users.manage'))<x-filament::button size="xs" color="danger" wire:click="revokeSession('{{ $s->id }}')" wire:confirm="{{ __('End this session?') }}">{{ __('Revoke') }}</x-filament::button>@endif
                </li>
            @empty
                <li class="p-3 text-gray-500">{{ __('No open sessions.') }}</li>
            @endforelse
        </ul>
    </section>

    <section aria-labelledby="hist-title">
        <h3 id="hist-title" class="font-semibold">{{ __('Sign-in history (last 50)') }}</h3>
        <div class="mt-2 overflow-x-auto rounded-xl border">
            <table class="w-full text-sm">
                <thead><tr class="border-b text-start"><th class="p-2 text-start">{{ __('When') }}</th><th class="p-2 text-start">{{ __('Result') }}</th><th class="p-2 text-start">IP</th><th class="p-2 text-start">{{ __('Device') }}</th></tr></thead>
                <tbody class="divide-y">
                    @foreach ($this->logins() as $l)
                        <tr><td class="p-2">{{ $l->created_at->toDayDateTimeString() }}</td><td class="p-2"><span @class(['font-semibold', 'text-danger-600' => in_array($l->event, ['failed', 'locked', 'two_factor_failed'], true)])>{{ str_replace('_', ' ', $l->event) }}</span></td><td class="p-2">{{ $l->ip }}</td><td class="p-2">{{ \Illuminate\Support\Str::limit((string) $l->device, 60) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
