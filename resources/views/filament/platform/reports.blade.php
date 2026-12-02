<x-filament-panels::page>
    @php($r = $this->report())
    <p class="text-sm">{{ __('Monthly recurring revenue now:') }} <strong>{{ $r['mrr'] === [] ? '0' : implode(' · ', $r['mrr']) }}</strong>. {{ __('Currencies are reported separately; no exchange rates are applied.') }}</p>
    <div class="overflow-x-auto rounded-xl border bg-white dark:bg-gray-900">
        <table class="w-full text-sm">
            <caption class="sr-only">{{ __('Revenue and growth by month') }}</caption>
            <thead class="border-b text-start">
                <tr>
                    <th scope="col" class="px-4 py-3 text-start">{{ __('Month') }}</th>
                    @foreach ($r['currencies'] as $c)<th scope="col" class="px-4 py-3 text-end">{{ __('Revenue (:currency)', ['currency' => $c]) }}</th>@endforeach
                    <th scope="col" class="px-4 py-3 text-end">{{ __('New restaurants') }}</th>
                    <th scope="col" class="px-4 py-3 text-end">{{ __('Paying restaurants lost') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @foreach ($r['rows'] as $row)
                    <tr>
                        <th scope="row" class="px-4 py-2 text-start font-medium">{{ $row['month'] }}</th>
                        @foreach ($row['revenue'] as $v)<td class="px-4 py-2 text-end tabular-nums">{{ $v }}</td>@endforeach
                        <td class="px-4 py-2 text-end tabular-nums">{{ $row['signups'] }}</td>
                        <td class="px-4 py-2 text-end tabular-nums">{{ $row['churned'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
