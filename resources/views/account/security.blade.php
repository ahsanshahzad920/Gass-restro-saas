<x-layouts.app :title="__('Security')">
    <h1 class="text-3xl font-extrabold">{{ __('Two-factor authentication') }}</h1>
    <p class="mt-2 max-w-prose text-ink-soft">{{ auth()->user()?->platformRole() !== null ? __('A second code at sign in keeps the platform and every restaurant\'s data safe even if a password leaks.') : __('A second code at sign in keeps your restaurant safe even if a password leaks.') }}
        @if ($required) {{ __('Your role requires it.') }} @endif</p>

    <section class="panel p-6 mt-8">
        @if ($enabled)
            <h2 class="text-xl font-bold">{{ __('It is on') }}</h2>
            @if ($recentlyConfirmed)
                <p class="mt-2">{{ __('Save these recovery codes somewhere safe. Each one works once if you lose your phone.') }}</p>
                <ul class="mt-4 grid gap-2 rounded-control bg-paper p-4 font-mono sm:grid-cols-2" dir="ltr">
                    @foreach ($user->recoveryCodes() as $code)<li>{{ $code }}</li>@endforeach
                </ul>
                <a href="{{ route('dashboard') }}" class="btn btn-primary mt-6">{{ __('I saved them, continue') }}</a>
            @else
                <div class="mt-4 flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">@csrf<button type="submit" class="btn btn-quiet">{{ __('Show new recovery codes') }}</button></form>
                    @unless ($required)
                        <form method="POST" action="{{ route('two-factor.disable') }}" data-confirm="{{ __('Turn off two-factor authentication?') }}">@csrf @method('DELETE')<button type="submit" class="btn btn-danger">{{ __('Turn off') }}</button></form>
                    @endunless
                </div>
            @endif
        @elseif ($enrolling)
            <h2 class="text-xl font-bold">{{ __('Scan this with your authenticator app') }}</h2>
            <div class="mt-5 grid gap-6 sm:grid-cols-[auto_1fr]">
                <div class="w-fit rounded-control border border-line bg-white p-3">{!! $user->twoFactorQrCodeSvg() !!}</div>
                <div>
                    <p class="text-ink-soft">{{ __('Or type this key:') }}</p>
                    <code class="mt-1 block break-all text-lg" dir="ltr">{{ \Laravel\Fortify\Fortify::currentEncrypter()->decrypt($user->two_factor_secret) }}</code>
                    <form method="POST" action="{{ route('two-factor.confirm') }}" class="mt-5 space-y-4">
                        @csrf
                        <x-field :label="__('Six digit code')" name="code" bag="confirmTwoFactorAuthentication" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus />
                        <button type="submit" class="btn btn-primary">{{ __('Turn on') }}</button>
                    </form>
                </div>
            </div>
        @else
            <h2 class="text-xl font-bold">{{ __('It is off') }}</h2>
            <p class="mt-2 text-ink-soft">{{ __('You need an authenticator app on your phone, such as Aegis, 2FAS or Google Authenticator.') }}</p>
            <form method="POST" action="{{ route('two-factor.enable') }}" class="mt-5">@csrf<button type="submit" class="btn btn-primary">{{ __('Set it up') }}</button></form>
        @endif
    </section>
</x-layouts.app>
