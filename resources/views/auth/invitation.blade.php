<x-layouts.auth :title="__('Join :restaurant', ['restaurant' => $invitation->tenant->name])"
    :sub="__('You are invited as :role.', ['role' => \App\Enums\TenantRole::tryFrom($invitation->role)?->label() ?? $invitation->role])">
    @if ($mismatch)
        <p class="mb-5">{{ __('This invitation is for :email, but you are signed in with a different account.', ['email' => $invitation->email]) }}</p>
        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="button button-primary">{{ __('Sign out and switch') }}</button></form>
    @else
        <form method="POST" action="{{ $action }}" class="space-y-5">
            @csrf
            @unless ($existing)
                <x-field :label="__('Email')" name="email_display" type="email" :value="$invitation->email" readonly autocomplete="username" />
                <x-field :label="__('Your name')" name="name" autocomplete="name" required autofocus />
                <x-field :label="__('Password')" name="password" type="password" autocomplete="new-password" required :hint="__('At least 12 characters, with letters and numbers.')" />
                <x-field :label="__('Repeat password')" name="password_confirmation" type="password" autocomplete="new-password" required />
            @endunless
            <button type="submit" class="button button-primary w-full text-lg">{{ __('Accept invitation') }}</button>
        </form>
    @endif
</x-layouts.auth>
