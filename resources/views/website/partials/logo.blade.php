<a href="{{ route('tenant.home') }}" class="flex shrink-0 items-center gap-2" aria-label="{{ tenant()->name }} – {{ __('Home') }}">
    @if ($logo = $site->getFirstMediaUrl('logo'))
        <img src="{{ $logo }}" alt="" class="h-11 w-auto max-w-40 object-contain" width="160" height="44">
    @else
        <span class="grid size-10 place-items-center rounded-full bg-[var(--ws-primary)] font-bold text-[var(--color-on-primary)]" aria-hidden="true">{{ mb_strtoupper(mb_substr(tenant()->name, 0, 1)) }}</span>
        <span class="ws-h text-xl font-bold">{{ tenant()->name }}</span>
    @endif
</a>
