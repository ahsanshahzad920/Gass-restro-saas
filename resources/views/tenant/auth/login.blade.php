<x-layouts.site :title="__('Sign in')" narrow>
    <h1 class="text-3xl font-extrabold">{{ __('Sign in') }}</h1>
    @if (session('staff_login_url'))
        <div class="mt-6 rounded-xl border border-primary/30 bg-primary-soft/40 p-4 text-sm">
            <p class="font-semibold">{{ __('This is a staff account.') }}</p>
            <p class="mt-1 text-ink-soft">{{ __('Staff and managers sign in to the back office, not the customer site.') }}</p>
            <a href="{{ session('staff_login_url') }}" class="link mt-2 inline-block font-semibold">{{ __('Go to the back-office sign-in →') }}</a>
        </div>
    @endif
    <form method="POST" action="{{ route('tenant.login.store') }}" class="mt-6 space-y-5">@csrf
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" required autofocus />
        <x-field :label="__('Password')" name="password" type="password" autocomplete="current-password" required />
        <div class="flex flex-wrap items-center justify-between gap-3"><span class="flex items-center gap-2"><input type="checkbox" id="remember" name="remember" value="1" class="size-5 accent-primary"><label for="remember">{{ __('Keep me signed in') }}</label></span><a class="link" href="{{ route('tenant.password.request') }}">{{ __('Forgot password?') }}</a></div>
        <button type="submit" class="btn btn-primary w-full text-lg">{{ __('Sign in') }}</button>
    </form>
    <p class="mt-8 text-ink-soft">{{ __('No account yet?') }} <a class="link" href="{{ route('tenant.register') }}">{{ __('Create one') }}</a></p>
</x-layouts.site>
