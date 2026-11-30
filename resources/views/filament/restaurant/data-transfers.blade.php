<x-filament-panels::page>
    {{ $this->table }}

    <section aria-labelledby="imports-title" class="panel p-6">
        <h2 id="imports-title" class="text-lg font-bold">{{ __('Recent imports') }}</h2>
        @forelse ($this->imports() as $import)
            <details class="mt-3 border-t border-line pt-3">
                <summary class="cursor-pointer">
                    {{ $import->dry_run ? __('Check only') : __('Import') }} · {{ $import->file_name }} ·
                    {{ __(':valid of :total rows valid', ['valid' => $import->valid_rows, 'total' => $import->total_rows]) }}
                    @unless ($import->dry_run) · {{ __(':count imported', ['count' => $import->imported_rows]) }} @endunless
                    · <time datetime="{{ $import->created_at->toIso8601String() }}">{{ $import->created_at->diffForHumans() }}</time>
                </summary>
                @if ($import->problems)
                    <ul class="mt-2 list-disc ps-6 text-ink-soft">
                        @foreach ($import->problems as $row => $messages)
                            <li>{{ __('Row :row', ['row' => $row]) }}: {{ implode(' ', $messages) }}</li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-2 text-ink-soft">{{ __('No problems found.') }}</p>
                @endif
            </details>
        @empty
            <p class="mt-2 text-ink-soft">{{ __('Nothing imported yet.') }}</p>
        @endforelse
    </section>
</x-filament-panels::page>
