@php($days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'])
<x-layouts.styleguide title="Charts" :page="$page">
    <x-sg id="stats" title="Figures"><div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4"><x-ui.stat label="Sales" :value="$usd->format(128450)" delta="+12%" against="vs last week" :trend="[4, 6, 5, 8, 7, 10, 9, 12]" /><x-ui.stat label="Sales in Lahore" :value="$pkr->format(1250000000)" delta="+3%" against="vs last week" :trend="[6, 6, 7, 7, 8, 8, 9, 9]" /><x-ui.stat label="Orders" value="214" delta="-4%" against="vs last week" :trend="[12, 11, 11, 10, 9, 10, 8, 9]" /><x-ui.stat label="Minutes to ready" value="17" delta="-2" better="down" against="vs last week" :trend="[22, 21, 20, 20, 19, 18, 18, 17]" /></div></x-sg>
    <x-sg id="lines" title="Over time">
        <div class="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-2"><x-chart.line title="Sales this week" sub="Every order type, in dollars" :scale="100" :labels="$days" :series="['Sales' => [64200, 58100, 71900, 80400, 121700, 146300, 98800]]" :format="fn ($v) => $usd->format((int) $v)" /><x-chart.line title="Orders by type" :labels="$days" :series="['Delivery' => [32, 28, 41, 44, 70, 82, 51], 'Pickup' => [18, 22, 20, 25, 34, 39, 28], 'Table' => [40, 35, 38, 47, 66, 91, 74]]" /></div>
    </x-sg>
    <x-sg id="bars" title="Compared">
        <div class="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-2"><x-chart.bars title="Orders by hour" :labels="['11', '12', '13', '14', '15', '16', '17', '18', '19', '20', '21', '22']" :series="['Orders' => [6, 18, 24, 11, 5, 4, 13, 27, 38, 42, 25, 9]]" /><x-chart.split title="Sales by category" :parts="['From the coals' => 48200, 'Small plates' => 31900, 'Rice and bread' => 22400, 'Drinks' => 15100, 'Desserts' => 9800, 'Set menus' => 3100]" :format="fn ($v) => $usd->format((int) $v)" /></div>
    </x-sg>
</x-layouts.styleguide>
