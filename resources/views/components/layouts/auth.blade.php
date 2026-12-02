@props(['title', 'sub' => null])
<x-layouts.base :title="$title" coral>
    <div class="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
        <main id="main" class="flex flex-col px-5 py-6 sm:px-10">
            <a href="{{ route('home') }}" class="self-start rounded-lg"><x-brand /></a>
            <div class="c-card mx-auto my-10 flex w-full max-w-md grow-0 flex-col justify-center p-6 sm:p-8">
                <h1 class="text-[22px] font-bold text-[var(--text-strong)]">{{ $title }}</h1>
                @if ($sub)
                    <p class="mt-2 text-sm text-ink-soft">{{ $sub }}</p>
                @endif
                <div class="mt-8">
                    <x-notice />
                    {{ $slot }}
                </div>
            </div>
        </main>
        <aside class="relative m-3 hidden overflow-hidden rounded-[18px] bg-[linear-gradient(160deg,#e8603c_0%,#b23f21_100%)] lg:flex lg:flex-col lg:justify-between">
            <x-table-scene class="mx-auto mt-6 w-full max-w-xl grow" />
            <p class="px-14 pb-14 font-display text-3xl font-bold leading-tight text-white">{{ __('Your menu, your orders, your own address on the web.') }}</p>
        </aside>
    </div>
</x-layouts.base>
