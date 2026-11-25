<x-layouts.base>
    <main id="main" class="flex min-h-dvh flex-col bg-basil-900 px-5 py-6 text-white sm:px-10">
        <div class="flex items-center justify-between gap-4"><x-brand light /><a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="button bg-white/10">{{ auth()->check() ? __('Dashboard') : __('Sign in') }}</a></div>
        <div class="mx-auto grid w-full max-w-6xl grow items-center gap-8 py-10 lg:grid-cols-2">
            <div>
                <h1 class="text-5xl font-extrabold sm:text-6xl">{{ __('Your restaurant, open on the web.') }}</h1>
                <p class="mt-5 max-w-md text-lg text-basil-100">{{ __('Publish your menu, take orders and keep every customer your own.') }}</p>
                <a href="{{ route('register') }}" class="button mt-8 bg-marigold-500 text-lg text-ink hover:bg-marigold-300">{{ __('Create your restaurant') }}</a>
            </div>
            <x-table-scene class="mx-auto w-full max-w-md" />
        </div>
    </main>
</x-layouts.base>
