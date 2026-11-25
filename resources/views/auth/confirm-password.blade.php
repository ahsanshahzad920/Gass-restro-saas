<x-layouts.auth :title="__('Confirm it is you')" :sub="__('Enter your password to open this protected page.')">
    <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-5">
        @csrf
        <x-field :label="__('Password')" name="password" type="password" autocomplete="current-password" required autofocus />
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Continue') }}</button>
    </form>
</x-layouts.auth>
