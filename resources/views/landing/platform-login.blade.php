<x-landing.layout :title="__('Platform sign-in')" :settings="$settings">
    <section class="lp-grain py-14 sm:py-20" aria-labelledby="platform-title">
        <div class="lp-container max-w-lg">
            <div class="lp-card p-6 sm:p-8">
                <h1 id="platform-title" class="text-3xl font-extrabold">{{ __('Platform sign-in') }}</h1>
                <p class="mt-4 rounded-xl border border-tomato-100 bg-tomato-50 px-4 py-3 font-medium" role="status">{{ session('notice') ?? __('Please sign in with a platform account.') }}</p>
                <p class="mt-4 text-ink-soft">{{ __('You are signed in as :email, which is not a platform account.', ['email' => auth()->user()?->email]) }}</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="lp-btn lp-btn-primary">{{ __('Sign out and use another account') }}</button>
                    </form>
                    <a href="{{ route('dashboard') }}" class="lp-btn lp-btn-ghost">{{ __('Back to my restaurant') }}</a>
                </div>
            </div>
        </div>
    </section>
</x-landing.layout>
