@props(['title', 'sub' => null])
<x-layouts.base :title="$title">
    <div class="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)]">
        <main id="main" class="flex flex-col px-5 py-6 sm:px-10">
            <a href="{{ route('home') }}" class="self-start rounded-lg"><x-brand /></a>
            <div class="mx-auto flex w-full max-w-md grow flex-col justify-center py-10">
                <h1 class="text-4xl font-extrabold">{{ $title }}</h1>
                @if ($sub)
                    <p class="mt-3 text-lg text-ink-soft">{{ $sub }}</p>
                @endif
                <div class="mt-8">
                    <x-notice />
                    {{ $slot }}
                </div>
            </div>
        </main>
        <aside class="relative hidden overflow-hidden rounded-s-[3rem] bg-basil-900 lg:flex lg:flex-col lg:justify-between">
            <x-table-scene class="mx-auto mt-6 w-full max-w-xl grow" />
            <p class="px-14 pb-14 font-display text-3xl font-bold leading-tight text-white">{{ __('Your menu, your orders, your own address on the web.') }}</p>
        </aside>
    </div>
</x-layouts.base>
