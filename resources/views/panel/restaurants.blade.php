<x-layouts.app :title="__('Your restaurants')">
    <h1 class="text-3xl font-extrabold">{{ __('Your restaurants') }}</h1>
    @forelse ($tenants as $tenant)
        <a href="{{ route('panel.home', $tenant->slug) }}" class="panel p-6 mt-4 flex flex-wrap items-center justify-between gap-3 hover:border-primary">
            <span class="font-display text-xl font-bold">{{ $tenant->name }}</span><x-status :status="$tenant->status" />
        </a>
    @empty
        <p class="panel p-6 mt-6 text-ink-soft">{{ __('You do not work at a restaurant yet. Ask the owner to invite you.') }}</p>
    @endforelse
</x-layouts.app>
