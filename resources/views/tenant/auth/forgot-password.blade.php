<x-layouts.site :title="__('Forgot password')" narrow>
    <h1 class="text-3xl font-extrabold">{{ __('Forgot your password?') }}</h1>
    <form method="POST" action="{{ route('tenant.password.email') }}" class="mt-6 space-y-5">@csrf
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" required autofocus />
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Send the link') }}</button>
    </form>
</x-layouts.site>
