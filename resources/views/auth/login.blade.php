<x-layouts.auth :title="__('Welcome back')" :sub="__('Sign in to run your restaurant.')">
    <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
        @csrf
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" required autofocus />
        <x-field :label="__('Password')" name="password" type="password" autocomplete="current-password" required />
        <div class="flex flex-wrap items-center justify-between gap-3">
            <label class="flex items-center gap-2"><input type="checkbox" name="remember" value="1" class="size-5 accent-basil-700">{{ __('Keep me signed in') }}</label>
            <a class="link" href="{{ route('password.request') }}">{{ __('Forgot password?') }}</a>
        </div>
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Sign in') }}</button>
    </form>
    <p class="mt-8 text-ink-soft">{{ __('New here?') }} <a class="link" href="{{ route('register') }}">{{ __('Create your restaurant') }}</a></p>
</x-layouts.auth>
