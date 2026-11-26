<x-filament-panels::page>
    <div class="grid gap-5 md:grid-cols-3">
        <x-ui.stat label="Sales today" value="$1,284.50" delta="+12%" against="vs last Friday" :trend="[4, 6, 5, 8, 7, 10, 9, 12]" />
        <x-ui.stat label="Orders" value="214" delta="-4%" against="vs last Friday" :trend="[12, 11, 11, 10, 9, 10, 8, 9]" />
        <x-ui.stat label="Minutes to ready" value="17" delta="-2" better="down" against="vs last Friday" :trend="[22, 21, 20, 20, 19, 18, 18, 17]" />
    </div>
    {{ $this->table }}
    {{ $this->form }}
    <x-chart.bars title="Orders by hour" :labels="['17', '18', '19', '20', '21', '22']" :series="['Orders' => [13, 27, 38, 42, 25, 9]]" />
</x-filament-panels::page>
