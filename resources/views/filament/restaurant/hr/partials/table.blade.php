{{-- Reusable read-only table for the employee 360° tabs. Expects: $head (array), $rows (iterable of arrays), $empty (string). --}}
<div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
    <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
        <thead class="bg-gray-50 dark:bg-gray-800/50">
            <tr>
                @foreach ($head as $h)
                    <th class="px-3 py-2 text-start text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $h }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
            @forelse ($rows as $cells)
                <tr>
                    @foreach ($cells as $cell)
                        <td class="px-3 py-2 text-sm">{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($head) }}" class="px-3 py-6 text-center text-sm text-gray-500">{{ $empty }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
