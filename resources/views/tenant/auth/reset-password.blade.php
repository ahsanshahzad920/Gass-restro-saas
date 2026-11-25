<x-layouts.site :title="__('New password')" narrow>
    <x-slot:head><meta name="referrer" content="no-referrer"></x-slot:head>
    <h1 class="text-3xl font-extrabold">{{ __('Choose a new password') }}</h1>
    <form method="POST" action="{{ route('tenant.password.update') }}" class="mt-6 space-y-5">@csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" :value="$email" required />
        <x-field :label="__('New password')" name="password" type="password" autocomplete="new-password" required :hint="__('At least 12 characters, with letters and numbers.')" />
        <x-field :label="__('Repeat password')" name="password_confirmation" type="password" autocomplete="new-password" required />
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Save password') }}</button>
    </form>
</x-layouts.site>
