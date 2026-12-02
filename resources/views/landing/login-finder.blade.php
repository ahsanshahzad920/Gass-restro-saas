<x-landing.layout :title="__('Log in')" :settings="$settings">
    <section class="lp-grain py-14 sm:py-20" aria-labelledby="finder-title">
        <div class="lp-container max-w-lg">
            <div class="lp-card p-6 sm:p-8">
                <h1 id="finder-title" class="text-3xl font-extrabold">{{ __('Log in to your restaurant') }}</h1>
                <form method="POST" action="{{ route('login.find') }}" class="mt-6 grid gap-4">
                    @csrf
                    <div class="grid gap-1.5">
                        <label for="address" class="font-semibold">{{ __('Enter your restaurant address') }}</label>
                        <div class="flex items-stretch overflow-hidden rounded-[0.875rem] border-[1.5px] border-line bg-white focus-within:border-ink">
                            <input id="address" name="address" type="text" value="{{ old('address') }}" required autocapitalize="off" spellcheck="false" autofocus
                                class="min-w-0 grow px-3.5 py-3 outline-none" placeholder="yourrestaurant" aria-describedby="address-hint @error('address') address-error @enderror">
                            <span class="flex items-center bg-paper px-3 text-sm text-ink-soft">.{{ config('dinein.central_domain') }}</span>
                        </div>
                        <p id="address-hint" class="text-sm text-ink-soft">{{ __('Your own domain works too.') }}</p>
                        @error('address')<p id="address-error" class="text-sm font-medium text-tomato-700" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="lp-btn lp-btn-primary">{{ __('Continue') }} →</button>
                </form>
                <p class="mt-6 text-sm text-ink-soft">{{ __('New here?') }} <a href="{{ route('signup') }}" class="font-semibold text-tomato-700 underline">{{ __('Start a free trial') }}</a></p>
                <p class="mt-2 text-sm text-ink-soft">{{ __('Platform team?') }} <a href="{{ route('platform.login') }}" class="font-semibold text-tomato-700 underline">{{ __('Sign in to the platform') }}</a></p>
            </div>
        </div>
    </section>
</x-landing.layout>
