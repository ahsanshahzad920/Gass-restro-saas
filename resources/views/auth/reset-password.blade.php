<x-layouts.auth :title="__('Choose a new password')">
    <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" :value="$request->query('email')" required />
        <x-field :label="__('New password')" name="password" type="password" autocomplete="new-password" required autofocus :hint="__('At least 12 characters, with letters and numbers.')" />
        <x-field :label="__('Repeat password')" name="password_confirmation" type="password" autocomplete="new-password" required />
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Save password') }}</button>
    </form>
</x-layouts.auth>
