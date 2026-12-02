@props(['title', 'nav' => [], 'home' => route('dashboard'), 'wide' => false])
<x-layouts.base :title="$title" dashboard coral>
    @if ($impersonating ?? false)
        <div role="alert" class="sticky top-0 z-40 flex flex-wrap items-center justify-between gap-3 bg-accent px-4 py-3 font-semibold text-on-accent sm:px-8">
            <span>{{ __('You are viewing :restaurant as an admin. Everything you do is recorded.', ['restaurant' => $tenant->name]) }}</span>
            <form method="POST" action="{{ route('impersonation.stop') }}">
                @csrf
                <button type="submit" class="btn bg-ink text-white">{{ __('Return to admin') }}</button>
            </form>
        </div>
    @endif
    <header class="border-b border-line bg-card">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center gap-x-6 gap-y-2 px-4 py-3 sm:px-8">
            <a href="{{ $home }}" class="rounded-lg"><x-brand /></a>
            @if ($nav)
                <nav aria-label="{{ __('Main') }}" class="order-3 -mx-1 flex w-full gap-1 overflow-x-auto sm:order-none sm:w-auto">
                    @foreach ($nav as $item)
                        <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                            class="whitespace-nowrap rounded-control px-3 py-2 font-semibold {{ $item['active'] ? 'bg-primary-soft text-on-primary-soft' : 'text-ink-soft hover:bg-sunken' }}">{{ $item['label'] }}</a>
                    @endforeach
                </nav>
            @endif
            <div class="ms-auto flex items-center gap-2">
                @unless ($impersonating ?? false)
                    <a href="{{ route('security') }}" class="rounded-control px-3 py-2 font-semibold text-ink-soft hover:bg-sunken">{{ __('Security') }}</a>
                @endunless
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-control px-3 py-2 font-semibold text-ink-soft hover:bg-sunken">{{ __('Sign out') }}</button>
                </form>
            </div>
        </div>
    </header>
    <main id="main" class="mx-auto {{ $wide ? 'max-w-6xl' : 'max-w-3xl' }} px-4 py-8 sm:px-8">
        <x-notice />
        {{ $slot }}
    </main>
</x-layouts.base>
