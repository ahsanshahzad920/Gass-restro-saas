<x-layouts.site :title="__('Staff sign in')" narrow>
    <h1 class="text-3xl font-extrabold">{{ __('Staff sign in') }}</h1>
    <p class="mt-2 text-ink-soft">{{ __('For :name team members — owners, managers, cashiers, waiters and kitchen staff.', ['name' => tenant()->name]) }}</p>
    <form method="POST" action="{{ route('tenant.staff.login.store') }}" class="mt-6 space-y-5">@csrf
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" required autofocus />
        <x-field :label="__('Password')" name="password" type="password" autocomplete="current-password" required />
        <button type="submit" class="btn btn-primary w-full text-lg">{{ __('Sign in to the back office') }}</button>
    </form>
    <p class="mt-8 text-ink-soft">{{ __('Looking to order instead?') }} <a class="link" href="{{ route('tenant.login') }}">{{ __('Customer sign in') }}</a></p>
</x-layouts.site>
