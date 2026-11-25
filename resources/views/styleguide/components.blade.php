<x-layouts.styleguide title="Components" :page="$page">
    <x-sg id="buttons" title="Buttons">
        <x-ui.table label="Button states" :columns="['Kind', 'Default', 'Focused', 'Unavailable', 'Working']" minWidth="46rem">
            @foreach (['primary' => ['Main action', 'Accept order'], 'accent' => ['Stand-out action', 'Start trial'], 'quiet' => ['Other actions', 'Print ticket'], 'bare' => ['Least important', 'Skip for now'], 'danger' => ['Cannot be undone', 'Cancel order']] as $variant => [$use, $text])
                <tr><th scope="row" class="font-semibold">{{ $use }}</th><td><x-ui.button :variant="$variant">{{ $text }}</x-ui.button></td><td><x-ui.button :variant="$variant" class="show-focus">{{ $text }}</x-ui.button></td><td><x-ui.button :variant="$variant" disabled>{{ $text }}</x-ui.button></td><td><x-ui.button :variant="$variant" busy>{{ $text }}</x-ui.button></td></tr>
            @endforeach
        </x-ui.table>
        <div class="sg-row mt-5"><x-ui.button icon="plus">Add a dish</x-ui.button><x-ui.button small variant="quiet">Small</x-ui.button><x-ui.tooltip id="tip-print" text="Print on the kitchen printer"><x-ui.button variant="quiet" icon="printer" label="Print" aria-describedby="tip-print" /></x-ui.tooltip>
            <x-ui.menu id="demo-menu" label="More actions"><x-ui.menu-item icon="pencil">Edit</x-ui.menu-item><x-ui.menu-item icon="printer">Print</x-ui.menu-item><x-ui.menu-item icon="trash-2" danger>Remove</x-ui.menu-item></x-ui.menu></div>
    </x-sg>
    <x-sg id="forms" title="Forms">
        <form class="panel grid gap-6 p-6 sm:grid-cols-2 sm:p-8" onsubmit="return false" novalidate>
            <x-ui.input label="Dish name" name="name" value="Charcoal lime chicken" class="sm:col-span-2" />
            <x-ui.money-input label="Price" name="price" :money="new \App\Support\Money\MoneyFormat('PKR', 'en_PK')" value="12,5oo" error="Use numbers only, such as 12500" />
            <x-ui.select label="Category" name="category" :options="['coals' => 'From the coals', 'small' => 'Small plates', 'sweet' => 'Desserts']" />
            <x-ui.input label="Description" name="description" rows="3" placeholder="What makes it good?" hint="One or two sentences read best on a phone." optional class="sm:col-span-2" />
            <x-ui.input label="Web address" name="slug" value="saffron-table" suffix=".example.com" dir="ltr" />
            <x-ui.input label="Order code" name="code" value="SAFFRON-1042" readonly />
            <x-ui.pills legend="Spice" name="spice" :options="['0' => 'None', '1' => 'Mild', '2' => 'Hot', '3' => 'Very hot']" value="2" class="sm:col-span-2" />
            <div class="grid content-start gap-4"><x-ui.toggle label="On the menu today" name="active" checked hint="Guests see the change at once." /><x-ui.toggle label="Featured" name="featured" /></div>
            <div class="grid content-start gap-3"><x-ui.checkbox name="halal" checked>Halal</x-ui.checkbox><x-ui.checkbox name="nuts">Contains nuts</x-ui.checkbox></div>
            <x-ui.upload label="Choose a photo or drop it here" name="photo" hint="JPG, PNG or WebP, up to 10 MB" accept="image/*" />
            <div class="flex flex-wrap content-end gap-3"><x-ui.button type="submit">Save dish</x-ui.button><x-ui.button variant="quiet">Discard changes</x-ui.button></div>
        </form>
    </x-sg>
    <x-sg id="feedback" title="Feedback">
        <div class="grid gap-3"><x-ui.alert title="Your website is live">Guests can order from today.</x-ui.alert><x-ui.alert tone="accent">Three dishes have no photo yet.</x-ui.alert><x-ui.alert tone="danger" title="The card payment failed">Ask the guest to try another card.</x-ui.alert></div>
        <div class="sg-row mt-5"><x-ui.chip>New</x-ui.chip><x-ui.chip tone="accent" shape="half">Cooking</x-ui.chip><x-ui.chip tone="primary" shape="tick">Ready</x-ui.chip><x-ui.chip tone="danger" shape="late">Late</x-ui.chip><x-ui.chip shape="bar">Cancelled</x-ui.chip><x-ui.chip tone="primary" shape="dot">Live</x-ui.chip></div>
        <div class="sg-row mt-5"><x-ui.button variant="quiet" data-toast="Dish saved">Show a message</x-ui.button><x-ui.button variant="quiet" data-toast="The printer is out of paper" data-tone="danger">Show a problem</x-ui.button><x-ui.button variant="quiet" data-dialog-open="demo-modal">Open a dialog</x-ui.button><x-ui.button variant="quiet" data-dialog-open="demo-drawer">Open a drawer</x-ui.button><x-ui.button variant="quiet" data-palette-open icon="search">Find or go to</x-ui.button></div>
        <div class="sg-row mt-5"><form action="{{ route('styleguide.echo') }}" data-optimistic="Ready" data-failed="That did not reach the kitchen. Please try again.">@csrf<x-ui.button type="submit">Mark ready</x-ui.button></form><form action="{{ route('styleguide.echo', ['fail' => 1]) }}" data-optimistic="Ready" data-failed="That did not reach the kitchen. Please try again.">@csrf<x-ui.button type="submit" variant="quiet">Mark ready, and fail</x-ui.button></form></div>
        <x-ui.modal id="demo-modal" title="Cancel order 1042?"><p>The guest gets a message and a full refund.</p><x-slot:actions><x-ui.button variant="quiet" data-dialog-close>Keep it</x-ui.button><x-ui.button variant="danger" data-dialog-close>Cancel order</x-ui.button></x-slot:actions></x-ui.modal>
        <x-ui.modal id="demo-drawer" title="Order 1042" drawer><p>Hina Qureshi, delivery.</p></x-ui.modal>
    </x-sg>
    <x-sg id="navigation" title="Navigation">
        <div class="grid gap-8"><x-ui.breadcrumbs :items="['Menu' => '#navigation', 'From the coals' => '#navigation', 'Charcoal lime chicken' => null]" />
            <x-ui.tabs id="demo-tabs" label="Dish" :tabs="['details' => 'Details', 'photos' => 'Photos', 'extras' => 'Extras']"><x-slot:details>Name, price and description.</x-slot:details><x-slot:photos>Up to six photos.</x-slot:photos><x-slot:extras>Sauces and sides.</x-slot:extras></x-ui.tabs>
            <x-ui.steps :steps="['Restaurant', 'Template', 'Logo and colours', 'First dishes', 'Go live']" :current="3" />
            <x-ui.page-header title="Menu" sub="42 dishes in 6 categories"><x-slot:actions><x-ui.button variant="quiet">Import</x-ui.button><x-ui.button icon="plus">Add a dish</x-ui.button></x-slot:actions></x-ui.page-header>
            <x-ui.accordion :items="['Can guests order ahead?' => 'Yes, up to seven days ahead within your opening hours.', 'Who delivers?' => 'You do, inside the zones and fees you set.']" /></div>
    </x-sg>
    <x-sg id="data" title="Cards, people and limits">
        <div class="grid gap-6 lg:grid-cols-3"><x-ui.card title="Team" aside="3 on shift" :level="3"><ul class="grid gap-3">@foreach (['Amira Khan' => 'Owner', 'Noor Ali' => 'Manager', 'Tom Adeyemi' => 'Kitchen'] as $person => $role)<li class="flex items-center gap-3"><x-ui.avatar :name="$person" /><span><span class="block font-semibold leading-tight">{{ $person }}</span><span class="text-sm text-ink-soft">{{ $role }}</span></span></li>@endforeach</ul></x-ui.card>
            <x-ui.card title="Plan" :level="3"><div class="grid gap-5"><x-ui.meter label="Dishes" :value="42" :max="50" /><x-ui.meter label="Orders this month" :value="118" :max="200" /></div></x-ui.card>
            <x-ui.stat label="Sales today" value="$1,284.50" delta="+12%" against="vs last Friday" :trend="[4, 6, 5, 8, 7, 10, 9, 12]" /></div>
    </x-sg>
    <x-sg id="loading" title="Loading"><div class="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-2"><x-ui.skeleton kind="table" /><x-ui.skeleton kind="card" /></div></x-sg>
    <x-sg id="empty" title="Empty">
        <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-3">
            <div class="panel"><x-ui.empty title="No open orders" scene="orders">New ones ring and appear here.</x-ui.empty></div>
            <div class="panel"><x-ui.empty title="No bookings tonight" scene="bookings">Guests can book from your website.<x-slot:action><x-ui.button variant="quiet" small>Add a booking</x-ui.button></x-slot:action></x-ui.empty></div>
            <div class="panel"><x-ui.empty title="Your menu is empty" scene="menu">Start with one category and three dishes.<x-slot:action><x-ui.button small icon="plus">Add a dish</x-ui.button></x-slot:action></x-ui.empty></div>
            <div class="panel"><x-ui.empty title="Nothing found" scene="search">Try a shorter word.</x-ui.empty></div>
            <div class="panel"><x-ui.empty title="Just you so far" scene="team">Invite the people who run the kitchen and the floor.</x-ui.empty></div>
        </div>
    </x-sg>
</x-layouts.styleguide>
