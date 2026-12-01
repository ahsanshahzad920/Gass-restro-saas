<x-layouts.app :title="__('Backups')" wide :nav="\App\Support\Navigation::admin()">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-3xl font-extrabold">{{ __('Database backups') }}</h1>
        <form method="POST" action="{{ route('admin.backups.store') }}">@csrf<button type="submit" class="btn btn-primary min-h-12">{{ __('Back up now') }}</button></form>
    </div>
    <x-ui.alert tone="danger" class="mt-6" :title="__('Restoring replaces every restaurant’s data')">
        {{ __('One database holds all restaurants. A safety backup is made first, and a file whose integrity check fails is refused. Restaurant owners download their own data from their Backups screen instead.') }}
    </x-ui.alert>
    <div class="panel scroll mt-6">
        <table class="w-full min-w-[48rem] text-start">
            <thead class="border-b border-line text-sm text-ink-soft"><tr>@foreach ([__('Made'), __('Kind'), __('Size'), __('Integrity (SHA-256)'), __('Restored'), ''] as $heading)<th scope="col" class="px-5 py-3 text-start font-semibold">{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($backups as $backup)
                    <tr class="border-b border-line align-top last:border-0">
                        <td class="px-5 py-3">{{ $backup->created_at->format('d M Y H:i') }}<span class="block text-sm text-ink-soft">{{ basename($backup->path) }}</span></td>
                        <td class="px-5 py-3">{{ __(ucfirst($backup->kind)) }}</td>
                        <td class="px-5 py-3 tabular-nums">{{ number_format($backup->size / 1048576, 1) }} MB</td>
                        <td class="px-5 py-3 font-mono text-xs"><bdi dir="ltr">{{ substr($backup->sha256, 0, 16) }}…</bdi></td>
                        <td class="px-5 py-3">{{ $backup->restored_at?->format('d M Y H:i') ?? '—' }}@if ($backup->restoredBy)<span class="block text-sm text-ink-soft">{{ $backup->restoredBy->name }}</span>@endif</td>
                        <td class="px-5 py-3">
                            <details><summary class="btn btn-danger btn-small cursor-pointer">{{ __('Restore') }}</summary>
                                <form method="POST" action="{{ route('admin.backups.restore', $backup) }}" class="mt-3 grid gap-2">@csrf
                                    <x-field :label="__('Your password')" name="password" type="password" required autocomplete="current-password" />
                                    <x-field :label="__('Type RESTORE to confirm')" name="confirm" required />
                                    <button type="submit" class="btn btn-danger">{{ __('Restore this backup') }}</button>
                                </form>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-6 text-ink-soft">{{ __('No backups yet.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $backups->links() }}</div>
</x-layouts.app>
