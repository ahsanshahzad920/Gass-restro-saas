<x-layouts.app :title="$account->name" :nav="\App\Support\Navigation::admin()">
    <h1 class="text-3xl font-extrabold">{{ $account->name }}</h1>
    <p class="mt-2 break-all text-ink-soft">{{ $account->email }}</p>

    <section class="panel p-6 mt-8">
        <h2 class="text-xl font-bold">{{ __('Two-factor authentication') }}</h2>
        @if (! $account->hasEnabledTwoFactorAuthentication())
            <p class="mt-2 text-ink-soft">{{ $account->must_enrol_two_factor ? __('It was reset. They will set it up at the next sign in.') : __('It is not set up.') }}</p>
        @elseif ($isSelf)
            <p class="mt-2 text-ink-soft">{{ __('You cannot reset your own. Ask another admin, or use the command line if you are the only one.') }}</p>
        @else
            <p class="mt-2 text-ink-soft">{{ __('For someone who lost their phone and recovery codes. Make sure it is really them first. They are signed out everywhere, get an email, and set it up again at the next sign in.') }}</p>
            <form method="POST" action="{{ route('admin.users.reset-two-factor', $account->ulid) }}" class="mt-5 space-y-4" data-confirm="{{ __('Reset two-factor authentication for this person?') }}">
                @csrf
                <x-field :label="__('Reason, kept in the log')" name="reason" bag="resetTwoFactor" minlength="5" maxlength="255" required />
                <x-field :label="__('Your password')" name="password" type="password" bag="resetTwoFactor" autocomplete="current-password" required />
                <button type="submit" class="btn btn-danger">{{ __('Reset two-factor') }}</button>
            </form>
        @endif
    </section>

    <section class="panel p-6 mt-6">
        <h2 class="text-xl font-bold">{{ __('Security history') }}</h2>
        <ul class="mt-4 divide-y divide-line">
            @forelse ($activities as $activity)
                <li class="py-3"><span class="flex flex-wrap justify-between gap-2"><span class="font-semibold">{{ $activity->description }}</span><time class="text-sm text-ink-soft" datetime="{{ $activity->created_at->toIso8601String() }}">{{ $activity->created_at->diffForHumans() }}</time></span>
                    <span class="text-sm text-ink-soft">{{ $activity->causer?->name ?? __('Command line') }}@if ($activity->properties['reason'] ?? null): {{ $activity->properties['reason'] }}@endif</span></li>
            @empty
                <li class="py-3 text-ink-soft">{{ __('Nothing recorded yet.') }}</li>
            @endforelse
        </ul>
    </section>
</x-layouts.app>
