<x-filament-panels::page>
    @php($tz = \App\Support\UserTime::zone())
    <div class="rounded-xl border border-danger-300 bg-danger-50 p-4 text-sm text-danger-900 dark:border-danger-700 dark:bg-danger-950 dark:text-danger-100">
        {{ __('One database holds every restaurant. Restoring replaces all of it — a safety backup is made first, and a file whose integrity check fails is refused. Restaurant owners download their own data from their Backups screen.') }}
    </div>

    <div class="mt-4 overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
            <thead class="bg-gray-50 dark:bg-gray-800/50">
                <tr>
                    @foreach ([__('Made'), __('Kind'), __('Size'), __('Integrity (SHA-256)'), __('Restored'), ''] as $h)
                        <th class="px-4 py-2 text-start text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $h }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-sm dark:divide-gray-800">
                @forelse ($this->backups() as $backup)
                    <tr class="align-top">
                        <td class="px-4 py-3">{{ $backup->created_at?->tz($tz)->format('d M Y H:i') }}<span class="block text-xs text-gray-500">{{ basename($backup->path) }}</span></td>
                        <td class="px-4 py-3">{{ __(ucfirst((string) $backup->kind)) }}</td>
                        <td class="px-4 py-3 tabular-nums">{{ number_format($backup->size / 1048576, 1) }} MB</td>
                        <td class="px-4 py-3 font-mono text-xs"><bdi dir="ltr">{{ substr($backup->sha256, 0, 16) }}…</bdi></td>
                        <td class="px-4 py-3">{{ $backup->restored_at?->tz($tz)->format('d M Y H:i') ?? '—' }}@if ($backup->restoredBy)<span class="block text-xs text-gray-500">{{ $backup->restoredBy->name }}</span>@endif</td>
                        <td class="px-4 py-3 text-end">
                            <button type="button" wire:click="mountAction('restore', { backup: {{ $backup->id }} })" class="font-semibold text-danger-700 hover:underline dark:text-danger-400">{{ __('Restore') }}</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">{{ __('No backups yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
