<div>
    @if ($gauge)<x-nav.gauge :percent="$gauge['percent']" :value="$gauge['value']" :label="$gauge['label']" />@endif
    <button type="button" data-palette-open class="c-sidebar-search mt-3 flex w-full items-center gap-2 rounded-[10px] border border-[var(--control-border)] bg-[var(--card-solid)] px-3 py-2 text-[13px] font-medium text-[var(--text-muted)] hover:bg-[var(--card-tint)]">
        <x-filament::icon icon="lucide-search" class="size-4 shrink-0 text-[var(--text-icon)]" /><span class="c-sidebar-search-label truncate">{{ __('Find or go to') }}</span>
        <kbd class="c-sidebar-search-label ms-auto whitespace-nowrap rounded-md border border-[var(--control-border)] bg-[var(--card-tint)] px-1.5 text-[11px]" dir="ltr">Ctrl K</kbd>
    </button>
</div>
