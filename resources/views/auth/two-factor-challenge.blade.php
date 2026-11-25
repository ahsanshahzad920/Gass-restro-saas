<x-layouts.auth :title="__('Two-factor code')" :sub="__('Enter the six digits from your authenticator app.')">
    <form method="POST" action="{{ route('two-factor.login.store') }}" class="space-y-5">
        @csrf
        <x-field :label="__('Code')" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus class="text-center font-display text-3xl tracking-[0.4em]" />
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Continue') }}</button>
    </form>
    <details class="mt-8" @if ($errors->has('recovery_code')) open @endif>
        <summary class="link cursor-pointer">{{ __('Use a recovery code instead') }}</summary>
        <form method="POST" action="{{ route('two-factor.login.store') }}" class="mt-4 space-y-4">
            @csrf
            <x-field :label="__('Recovery code')" name="recovery_code" autocomplete="off" required />
            <button type="submit" class="button button-quiet">{{ __('Use recovery code') }}</button>
        </form>
    </details>
</x-layouts.auth>
