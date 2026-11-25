<x-layouts.site :title="__('Create account')" narrow>
    <h1 class="text-3xl font-extrabold">{{ __('Create account') }}</h1>
    <p class="mt-2 text-ink-soft">{{ __('Your account is for :restaurant only.', ['restaurant' => tenant()->name]) }}</p>
    <form method="POST" action="{{ route('tenant.register.store') }}" class="mt-6 space-y-5">@csrf
        <x-field :label="__('Name')" name="name" autocomplete="name" required autofocus />
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" required />
        <x-field :label="__('Phone (optional)')" name="phone" type="tel" autocomplete="tel" />
        <x-field :label="__('Password')" name="password" type="password" autocomplete="new-password" required :hint="__('At least 12 characters, with letters and numbers.')" />
        <x-field :label="__('Repeat password')" name="password_confirmation" type="password" autocomplete="new-password" required />
        <label class="flex items-start gap-2.5"><input type="checkbox" name="accepts_marketing" value="1" class="mt-1 size-5 shrink-0 accent-basil-700"><span>{{ __('Send me offers by email') }}</span></label>
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Create account') }}</button>
    </form>
</x-layouts.site>
