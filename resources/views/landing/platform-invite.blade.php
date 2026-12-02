<x-landing.layout :title="__('Accept invitation')" :settings="$settings">
    <section class="lp-grain py-14 sm:py-20" aria-labelledby="inv-title">
        <div class="lp-container max-w-lg">
            <div class="lp-card p-6 sm:p-8">
                <h1 id="inv-title" class="text-3xl font-extrabold">{{ __('Welcome, :name', ['name' => $account->name]) }}</h1>
                <p class="mt-2 text-ink-soft">{{ __('Choose a password for :email. Next you set up two-factor authentication.', ['email' => $account->email]) }}</p>
                <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6 grid gap-4">
                    @csrf
                    <label class="grid gap-1.5 font-semibold">{{ __('Password') }}
                        <input type="password" name="password" autocomplete="new-password" required class="lp-input" aria-describedby="pw-hint">
                        <span id="pw-hint" class="text-sm font-normal text-ink-soft">{{ __('At least :n characters, upper and lower case and a number.', ['n' => max(12, (int) $settings->get('security.password_min', '12'))]) }}</span>
                    </label>
                    <label class="grid gap-1.5 font-semibold">{{ __('Repeat password') }}<input type="password" name="password_confirmation" autocomplete="new-password" required class="lp-input"></label>
                    @error('password')<p class="text-sm font-medium text-tomato-700" role="alert">{{ $message }}</p>@enderror
                    <button type="submit" class="lp-btn lp-btn-primary">{{ __('Set password and continue') }} →</button>
                </form>
            </div>
        </div>
    </section>
</x-landing.layout>
