<x-filament-panels::page>
    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
        @foreach ($this->widgets() as $label => $value)
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __($label) }}</p>
                <p class="mt-1 text-2xl font-bold tabular-nums">{{ $value }}</p>
            </div>
        @endforeach
    </div>
    <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">{{ __('Each tile respects your permissions. Payroll figures must be verified against local law.') }}</p>
</x-filament-panels::page>
