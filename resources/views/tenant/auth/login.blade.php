<x-layouts.site :title="__('Sign in')" narrow>
    <h1 class="text-3xl font-extrabold">{{ __('Sign in') }}</h1>
    <form method="POST" action="{{ route('tenant.login.store') }}" class="mt-6 space-y-5">@csrf
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" required autofocus />
        <x-field :label="__('Password')" name="password" type="password" autocomplete="current-password" required />
        <div class="flex flex-wrap items-center justify-between gap-3"><label class="flex items-center gap-2"><input type="checkbox" name="remember" value="1" class="size-5 accent-basil-700">{{ __('Keep me signed in') }}</label><a class="link" href="{{ route('tenant.password.request') }}">{{ __('Forgot password?') }}</a></div>
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Sign in') }}</button>
    </form>
    <p class="mt-8 text-ink-soft">{{ __('No account yet?') }} <a class="link" href="{{ route('tenant.register') }}">{{ __('Create one') }}</a></p>
</x-layouts.site>
