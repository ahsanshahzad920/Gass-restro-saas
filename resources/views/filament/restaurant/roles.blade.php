<x-filament-panels::page>
    @if (($news = $this->rolesWithNews()) > 0)
        <div role="status" class="panel flex items-start gap-3 p-4">
            <x-ui.icon name="sparkles" class="mt-0.5 size-5 text-primary-ink" />
            <p>{{ trans_choice(':count copied role has new permissions to review. They stay off until you tick them.|:count copied roles have new permissions to review. They stay off until you tick them.', $news, ['count' => $news]) }}</p>
        </div>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
