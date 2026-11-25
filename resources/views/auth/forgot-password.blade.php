<x-layouts.auth :title="__('Forgot your password?')" :sub="__('Tell us your email and we will send you a link to choose a new one.')">
    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" required autofocus />
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Send the link') }}</button>
    </form>
    <p class="mt-8"><a class="link" href="{{ route('login') }}">{{ __('Back to sign in') }}</a></p>
</x-layouts.auth>
