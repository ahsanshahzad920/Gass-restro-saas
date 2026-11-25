<x-layouts.auth :title="__('Open your restaurant online')" :sub="__('Set up takes a few minutes. Your website opens once you confirm your email and choose a plan or trial.')">
    <form method="POST" action="{{ route('register.store') }}" class="space-y-5">
        @csrf
        <x-field :label="__('Your name')" name="name" autocomplete="name" required autofocus />
        <x-field :label="__('Email')" name="email" type="email" autocomplete="username" required />
        <x-field :label="__('Restaurant name')" name="restaurant_name" autocomplete="organization" data-slug-source required />
        <x-field :label="__('Web address')" name="slug" autocapitalize="none" spellcheck="false" data-slug-target required
            :suffix="'.'.config('dinein.central_domain')" :hint="__('You can connect your own domain later.')" />
        <x-field :label="__('Password')" name="password" type="password" autocomplete="new-password" required :hint="__('At least 12 characters, with letters and numbers.')" />
        <x-field :label="__('Repeat password')" name="password_confirmation" type="password" autocomplete="new-password" required />
        <div>
            <label class="flex items-start gap-2.5"><input type="checkbox" name="terms" value="1" required class="mt-1 size-5 shrink-0 accent-basil-700" @checked(old('terms'))><span>{{ __('I agree to the terms of service and privacy policy.') }}</span></label>
            @error('terms')<p class="mt-1.5 text-sm font-medium text-beet-600">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="button button-primary w-full text-lg">{{ __('Create my restaurant') }}</button>
    </form>
    <p class="mt-8 text-ink-soft">{{ __('Already have an account?') }} <a class="link" href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
</x-layouts.auth>
