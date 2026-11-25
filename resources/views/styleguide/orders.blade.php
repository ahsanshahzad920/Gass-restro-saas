<x-layouts.styleguide title="Orders and shell" :page="$page">
    <x-sg id="cue" title="New order" note="Seen, heard and read out, and it stays until someone takes it.">
        <x-orders.new-order-cue number="1043" text="Delivery for Farah Siddiqui, 4 dishes" />
        <div class="sg-row mt-4"><x-ui.button variant="quiet" icon="bell-ring" data-order-demo>Play a new order</x-ui.button><label class="flex items-center gap-3 font-semibold"><input type="checkbox" role="switch" class="toggle" data-order-sound checked><x-ui.icon name="volume-2" />Bell</label></div>
    </x-sg>
    <x-sg id="shell" title="Dashboard shell">
        <div class="grid grid-cols-[minmax(0,1fr)] overflow-hidden rounded-card border border-line lg:grid-cols-[17.5rem_minmax(0,1fr)]">
            <x-nav.sidebar :gauge="['percent' => 64, 'value' => '1h 48m', 'label' => 'left in dinner']" place="Saffron Table" person="Amira Khan" :groups="[
                [['label' => 'Orders', 'icon' => 'bell-ring', 'url' => '#shell', 'active' => true, 'count' => 7, 'countLabel' => 'open'], ['label' => 'Kitchen', 'icon' => 'chef-hat', 'url' => '#shell', 'count' => 4, 'countLabel' => 'cooking'], ['label' => 'Tables', 'icon' => 'armchair', 'url' => '#shell'], ['label' => 'Bookings', 'icon' => 'calendar-clock', 'url' => '#shell', 'count' => 2, 'countLabel' => 'new']],
                [['label' => 'Menu', 'icon' => 'book-open', 'url' => '#shell'], ['label' => 'Guests', 'icon' => 'users', 'url' => '#shell'], ['label' => 'Reports', 'icon' => 'chart-no-axes-column', 'url' => '#shell'], ['label' => 'Website', 'icon' => 'panels-top-left', 'url' => '#shell']],
            ]" />
            <div class="min-w-0 bg-paper p-5 sm:p-7" data-density="comfortable">
                <x-ui.page-header title="Orders" sub="7 open, 1 late"><x-slot:actions><x-ui.density /></x-slot:actions></x-ui.page-header>
                <x-ui.table class="mt-6" label="Open orders" minWidth="46rem" :columns="['Order', 'Guest', 'Waiting', 'Status', ['text' => 'Total', 'num' => true], ['text' => 'Actions', 'hidden' => true]]">
                    <x-orders.row :number="1042" type="delivery" guest="Hina Qureshi" dishes="3 dishes, no onion" :minutes="12" :promised="20" status="cooking" :total="3850" :money="$usd" action="Mark ready" />
                    <x-orders.row :number="1041" type="dine_in" guest="Table 7" dishes="2 dishes" :minutes="4" :promised="25" status="new" :total="2400" :money="$usd" action="Accept" />
                    <x-orders.row :number="1039" type="pickup" guest="Tom Adeyemi" dishes="1 dish" :minutes="31" :promised="20" status="cooking" :total="1650" :money="$usd" action="Mark ready" />
                    <x-orders.row :number="1038" type="delivery" guest="Lena Fischer" dishes="5 dishes, nut allergy" :minutes="18" :promised="30" status="ready" :total="7425" :money="$usd" action="Hand over" />
                </x-ui.table>
            </div>
        </div>
    </x-sg>
    <x-sg id="rows" title="Long content in rows">
        <div data-density="comfortable"><x-ui.table label="Long orders" minWidth="46rem" :columns="['Order', 'Guest', 'Waiting', 'Status', ['text' => 'Total', 'num' => true], ['text' => 'Actions', 'hidden' => true]]">
            <x-orders.row :number="1000042" type="delivery" guest="Maximiliana Wolfeschlegelsteinhausenbergerdorff-Featherstonehaugh" dishes="Grandmother's twelve-hour slow-braised lamb shoulder with burnt onion, double cheeseburger without pickles, three mint lemonades, dark chocolate cake, saffron rice and fourteen extras" :minutes="145" :promised="40" status="cooking" :total="125000000" :money="$pkr" action="Mark ready for the driver" />
            <x-orders.row :number="1044" type="pickup" guest="محترمہ فاطمہ زہرا صدیقی قریشی صاحبہ" dishes="دھیمی آنچ پر پکا ہوا دیسی مرغ کا شاہی قورمہ، دو روغنی نان، تازہ دہی اور پودینے کی چٹنی" :minutes="9" :promised="25" status="new" :total="1250000" :money="$pkr" action="Accept" />
            <x-orders.row :number="1045" type="dine_in" guest="Table 112, terrace, second floor, by the window" dishes="1 dish" :minutes="2" :promised="25" status="new" :total="99999999" :money="$usd" action="Accept" />
        </x-ui.table></div>
    </x-sg>
</x-layouts.styleguide>
