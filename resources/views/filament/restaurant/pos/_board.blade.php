{{-- Shared 3-panel POS body (menu · order · tables/orders/cash). Included by pos.blade.php and pos-new.blade.php.
     $cols sets the column proportions; all bindings call the same Pos component methods. --}}
{{-- Below 1024px the three columns become tabs. --}}
<nav class="grid grid-cols-3 gap-2 border-b border-line bg-card p-2 lg:hidden" aria-label="{{ __('POS sections') }}">
    @foreach (['menu' => __('Menu'), 'order' => __('Order'), 'tables' => __('Tables')] as $key => $label)
        <button type="button" class="{{ $tile }}" x-on:click="tab = '{{ $key }}'" :class="tab === '{{ $key }}' ? '{{ $on }}' : '{{ $off }}'" :aria-pressed="tab === '{{ $key }}'">
            {{ $label }} @if ($key === 'order' && $cart !== [])<span class="ms-1">({{ array_sum(array_column($cart, 'quantity')) }})</span>@endif
        </button>
    @endforeach
</nav>

@php($gridClass = ($cols ?? '') === '38fr_30fr_32fr' ? 'lg:grid-cols-[38fr_30fr_32fr]' : 'lg:grid-cols-[33fr_34fr_33fr]')
<div class="grid min-h-0 flex-1 gap-3 p-3 {{ $gridClass }}">
    {{-- 1. Menu --}}
    <section class="min-h-0 min-w-0 flex-col gap-3 lg:flex" :class="tab === 'menu' ? 'flex' : 'hidden'" aria-label="{{ __('Menu') }}">
        <label class="relative block">
            <span class="sr-only">{{ __('Search the menu') }}</span>
            <x-ui.icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-5 -translate-y-1/2 text-ink-soft" />
            <input type="search" x-ref="search" wire:model.live.debounce.250ms="search" class="input min-h-12 w-full ps-10" placeholder="{{ __('Search dishes (press /)') }}">
        </label>
        <div class="no-scrollbar flex gap-2 overflow-x-auto pb-1" role="tablist" aria-label="{{ __('Categories') }}">
            <button type="button" role="tab" aria-selected="{{ $categoryId === null ? 'true' : 'false' }}" wire:click="$set('categoryId', null)" @class([$tile, 'shrink-0 grid-flow-col gap-2', $on => $categoryId === null, $off => $categoryId !== null])>
                <x-ui.icon name="layout-grid" class="size-4" />{{ __('All categories') }}
            </button>
            @foreach ($this->categories() as $category)
                <button type="button" role="tab" aria-selected="{{ $categoryId === $category->id ? 'true' : 'false' }}" wire:click="$set('categoryId', {{ $category->id }})" @class([$tile, 'shrink-0 grid-flow-col gap-2', $on => $categoryId === $category->id, $off => $categoryId !== $category->id])>
                    <x-ui.icon name="utensils" class="size-4" />{{ $category->name }}
                </button>
            @endforeach
        </div>
        <div class="grid min-h-0 flex-1 auto-rows-min grid-cols-2 gap-3 overflow-y-auto pe-1 2xl:grid-cols-3">
            @forelse ($this->products() as $product)
                @php($soldOut = $product->sold_out_until?->isFuture())
                @php($photo = $product->getFirstMediaUrl('photo'))
                @php($sale = $product->getAttributes()['compare_at_minor'] ?? null)
                <button type="button" wire:click="add({{ $product->id }})" @disabled($soldOut)
                    class="group relative grid content-start gap-2 rounded-2xl border border-line bg-card p-2 text-start transition hover:border-primary disabled:cursor-not-allowed disabled:opacity-45"
                    aria-label="{{ $soldOut ? __(':item, sold out', ['item' => $product->name]) : __('Add :item', ['item' => $product->name]) }}">
                    <span class="grid aspect-[4/3] place-items-center overflow-hidden rounded-xl bg-sunken">
                        @if ($photo)<img src="{{ $photo }}" alt="" class="size-full object-cover" loading="lazy">@else<x-ui.icon name="utensils" class="size-8 text-ink-soft" />@endif
                    </span>
                    <span class="line-clamp-2 min-h-10 font-semibold leading-tight">{{ $product->name }}</span>
                    <span class="flex items-center justify-between gap-2">
                        <span class="flex items-baseline gap-1.5">
                            @if ($sale && $sale > $product->price_minor)<span class="text-sm text-ink-soft line-through tabular-nums">{{ $money($sale) }}</span>@endif
                            <span class="font-bold text-primary-ink tabular-nums">{{ $money($product->price_minor) }}</span>
                        </span>
                        @if ($soldOut)
                            <span class="pill">{{ __('Out of stock') }}</span>
                        @else
                            <span class="grid size-9 place-items-center rounded-full bg-primary text-on-primary" aria-hidden="true"><x-ui.icon name="plus" class="size-5" /></span>
                        @endif
                    </span>
                    @if ($product->addonGroups->isNotEmpty() || $product->variations->isNotEmpty())<span class="absolute start-3 top-3 rounded-full bg-card/90 px-2 py-0.5 text-xs font-semibold">{{ __('Options') }}</span>@endif
                </button>
            @empty
                <p class="col-span-full p-6 text-center text-ink-soft">{{ __('No dishes match.') }}</p>
            @endforelse
        </div>
    </section>

    {{-- 2. Current order --}}
    <section class="min-h-0 min-w-0 flex-col gap-3 rounded-2xl border border-line bg-card p-3 lg:flex" :class="tab === 'order' ? 'flex' : 'hidden'" aria-label="{{ __('Current order') }}">
        @if ($loaded = $this->order())
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-lg font-bold">{{ __('Order #:n', ['n' => $loaded->daily_number]) }} <span class="text-ink-soft">· {{ $loaded->table_name ?? $loaded->customer_name }}</span></h2>
                <button type="button" class="btn btn-quiet min-h-11" wire:click="newOrder">{{ __('New order') }}</button>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Waiter') }}</span>
                    <select wire:model="waiterId" wire:change="assignWaiter" class="input min-h-11"><option value="">{{ $loaded->waiter_id ? \App\Models\User::query()->whereKey($loaded->waiter_id)->value('name') : __('None') }}</option>@foreach ($this->staffOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Move to table') }}</span>
                    <select wire:change="moveTable($event.target.value)" class="input min-h-11"><option value="">{{ $loaded->table_name ?? __('Choose…') }}</option>@foreach ($this->tables()->where('status', \App\Enums\DiningTableStatus::Available) as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
            </div>
            <ul class="min-h-0 flex-1 divide-y divide-line overflow-y-auto">
                @foreach ($loaded->items->groupBy('batch') as $batch => $items)
                    @if ($loaded->items->max('batch') > 1)<li class="pt-2 text-sm font-semibold text-ink-soft">{{ __('Round :n', ['n' => $batch]) }}</li>@endif
                    @foreach ($items as $item)
                        @php($void = $item->kitchen_status === 'void')
                        <li class="flex items-center justify-between gap-3 py-2">
                            <span @class(['min-w-0', 'text-ink-soft line-through' => $void])>{{ $item->quantity }} × {{ $item->name }}@foreach ($item->addons as $a)<span class="block text-sm text-ink-soft">+ {{ $a->name }}</span>@endforeach</span>
                            <span class="flex shrink-0 items-center gap-2">
                                <span class="tabular-nums {{ $void ? 'text-ink-soft line-through' : '' }}">{{ $money($item->total_minor) }}</span>
                                @if ($this->newUi() && ! $void) @can('orders.manage')
                                    <button type="button" class="grid size-9 place-items-center rounded-full text-danger hover:bg-danger-soft" x-on:click="const r = prompt('{{ __('Reason to void this item?') }}'); if (r) $wire.voidItem({{ $item->id }}, r)" aria-label="{{ __('Void :item', ['item' => $item->name]) }}" title="{{ __('Void (manager)') }}"><x-ui.icon name="ban" class="size-4" /></button>
                                @endcan @endif
                            </span>
                        </li>
                    @endforeach
                @endforeach
                @if ($cart !== [])
                    <li class="pt-2 text-sm font-semibold text-primary-ink">{{ __('New round, not sent yet') }}</li>
                    @foreach ($cart as $i => $line)
                        <li class="flex items-center justify-between gap-2 py-2" wire:key="new-{{ $i }}"><span>{{ $line['quantity'] }} × {{ $line['name'] }}</span>
                            <span class="flex items-center gap-1"><span class="tabular-nums">{{ $money($line['unit'] * $line['quantity']) }}</span>
                                <button type="button" class="grid size-11 place-items-center rounded-full text-danger" wire:click="remove({{ $i }})" aria-label="{{ __('Remove :item', ['item' => $line['name']]) }}"><x-ui.icon name="trash-2" class="size-4" /></button></span></li>
                    @endforeach
                @else
                    <li class="py-3 text-sm text-ink-soft">{{ __('Tap dishes to add a new round to this order.') }}</li>
                @endif
            </ul>
            @if ($cart !== [])<button type="button" class="btn min-h-12 border border-primary bg-primary-soft text-on-primary-soft" wire:click="send">{{ __('Send new items to the kitchen') }}</button>@endif
            <div class="rounded-xl bg-sunken p-3">
                <p class="flex justify-between"><span>{{ __('Paid') }}</span><span class="tabular-nums">{{ $money($loaded->total_minor - $this->due($loaded)) }}</span></p>
                @if ($loaded->refunded_minor > 0)
                    <p class="flex justify-between text-danger"><span>{{ __('Refunded') }}</span><span class="tabular-nums">−{{ $money($loaded->refunded_minor) }}</span></p>
                    <p class="mt-1 flex items-center justify-between"><span class="pill bg-danger-soft text-danger">{{ $loaded->payment_status?->value === 'refunded' ? __('Refunded') : __('Partially refunded') }}</span><span class="font-semibold tabular-nums">{{ __('Net :amount', ['amount' => $money($loaded->total_minor - $this->due($loaded) - $loaded->refunded_minor)]) }}</span></p>
                @endif
                <p class="flex justify-between text-2xl font-extrabold text-primary-ink"><span>{{ $loaded->total_minor - $this->due($loaded) > 0 && $this->due($loaded) > 0 ? __('Balance due') : __('Due') }}</span><span class="tabular-nums">{{ $money($this->due($loaded)) }}</span></p>
            </div>
            @if ($this->due($loaded) <= 0 && $loaded->paymentState() === 'paid')
                <div class="flex items-center justify-center gap-1.5 rounded-xl px-3 py-2 font-bold" style="background:#15803d;color:#fff"><x-ui.icon name="check" class="size-4" />{{ __('Paid in full') }}</div>
            @endif
            @php($settled = $this->due($loaded) <= 0)
            <div class="flex flex-wrap items-center gap-2">
                @if (! $settled)
                    {{-- A quieter danger-outline button so Cancel isn't the loudest thing on screen. --}}
                    @can('orders.cancel')<button type="button" class="btn btn-small min-h-11 border border-danger bg-transparent text-danger" x-on:click="modal = 'cancel'">{{ __('Cancel order') }}</button>@endcan
                @endif
                @if ($loaded->payments()->exists()) @can('orders.refund')<button type="button" class="btn btn-quiet btn-small min-h-11" x-on:click="modal = 'refund'">{{ __('Refund') }}</button>@endcan @endif
                @if ($settled)
                    <button type="button" class="btn btn-quiet btn-small min-h-11" x-on:click="window.posPrint(@js(route('panel.orders.receipt', [tenant()->slug, $loaded->id]).'?reprint=1'))"><x-ui.icon name="printer" class="size-4" />{{ __('Reprint') }}</button>
                    @if (! in_array($loaded->status->value, ['completed', 'cancelled'], true)) @can('orders.status')
                        <button type="button" class="btn btn-quiet btn-small min-h-11" wire:click="completeOrder" wire:confirm="{{ $loaded->dining_table_id ? __('Complete this order and free the table?') : __('Complete this order?') }}"><x-ui.icon name="check-check" class="size-4" />{{ __('Complete order') }}</button>
                    @endcan @endif
                    <button type="button" class="btn btn-primary ms-auto min-h-12" wire:click="newOrder">{{ __('New order') }}</button>
                @else
                    <button type="button" class="btn btn-primary ms-auto min-h-14 flex-1 whitespace-nowrap text-lg" wire:click="startPayment">{{ $loaded->total_minor - $this->due($loaded) > 0 && $this->due($loaded) > 0 ? __('Pay balance due') : __('Pay & Fire') }} · {{ $money($this->due($loaded)) }}</button>
                @endif
            </div>
        @else
            {{-- 2 columns until the board is wide enough for 4, so "Collection" always fits on one line. --}}
            <div class="grid grid-cols-2 gap-2 2xl:grid-cols-4" role="radiogroup" aria-label="{{ __('Order type') }}">
                @foreach (['dine_in' => ['armchair', __('Dine in')], 'pickup' => ['shopping-bag', __('Pickup')], 'delivery' => ['bike', __('Delivery')], 'collection' => ['clock', __('Collection')]] as $value => [$icon, $label])
                    <label @class([$tile, 'min-w-0 cursor-pointer grid-flow-col gap-1.5 px-2', $on => $orderType === $value, $off => $orderType !== $value])>
                        <input type="radio" class="sr-only" wire:model.live="orderType" value="{{ $value }}"><x-ui.icon :name="$icon" class="size-4 shrink-0" /><span class="truncate">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            @if ($orderType === 'collection')
                <label class="flex items-center gap-2"><span class="font-medium">{{ __('Pickup time') }}</span><input type="datetime-local" wire:model="pickupAt" class="input min-h-11 flex-1"></label>
            @endif
            @if ($orderType === 'delivery' && $this->newUi())
                <div class="grid gap-2 rounded-xl border border-line p-2">
                    <label class="grid gap-1"><span class="text-sm font-medium">{{ __('Delivery zone') }}</span>
                        <select wire:model.live="deliveryZoneId" class="input min-h-11"><option value="">{{ __('Outside the zones') }}</option>@foreach ($this->deliveryZoneOptions() as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>
                    <input type="text" wire:model="deliveryAddress" class="input min-h-11" maxlength="200" placeholder="{{ __('Delivery address') }}">
                    @error('deliveryZoneId')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
            @endif

            @if ($growth)
                <div class="flex items-start gap-2">
                    <div class="min-w-0 flex-1">
                        @if ($picked = $this->customer())
                            <p class="flex min-h-11 items-center justify-between gap-2 rounded-xl bg-sunken px-3"><span class="truncate"><x-ui.icon name="user" class="me-1 inline size-4" />{{ $picked->name }} · {{ trans_choice(':count point|:count points', (int) $picked->points_balance, ['count' => (int) $picked->points_balance]) }}</span>
                                <button type="button" class="btn btn-quiet btn-small" wire:click="$set('customerId', null)">{{ __('Change') }}</button></p>
                        @else
                            <label class="relative block"><span class="sr-only">{{ __('Customer (name or phone)') }}</span>
                                <x-ui.icon name="user-search" class="pointer-events-none absolute start-3 top-1/2 size-5 -translate-y-1/2 text-ink-soft" />
                                <input type="search" wire:model.live.debounce.300ms="customerSearch" class="input min-h-11 w-full ps-10" placeholder="{{ __('Customer name or phone') }}"></label>
                            @if ($this->customerMatches()->isNotEmpty() || mb_strlen(trim($customerSearch)) >= 2)
                                <div class="mt-1 grid gap-1 rounded-xl border border-line bg-card p-1">
                                    @foreach ($this->customerMatches() as $match)
                                        <button type="button" class="min-h-11 rounded-lg px-3 text-start hover:bg-sunken" wire:click="pickCustomer({{ $match->id }})">{{ $match->name }} @if ($match->phone)<span class="text-ink-soft">· {{ $match->phone }}</span>@endif</button>
                                    @endforeach
                                    <div class="flex gap-2 p-1"><input type="tel" wire:model="newPhone" class="input min-h-11 flex-1" placeholder="{{ __('Phone') }}" aria-label="{{ __('Phone for the new customer') }}"><button type="button" class="btn btn-quiet min-h-11" wire:click="addCustomer">{{ __('Add “:name”', ['name' => \Illuminate\Support\Str::limit($customerSearch, 16)]) }}</button></div>
                                </div>
                            @endif
                        @endif
                    </div>
                    <button type="button" class="btn btn-quiet btn-icon min-h-11 min-w-11" x-on:click="modal = 'details'" aria-label="{{ __('Order note and guests') }}"><x-ui.icon name="ellipsis-vertical" class="size-5" /></button>
                </div>
            @endif

            <ul class="min-h-0 flex-1 divide-y divide-line overflow-y-auto" aria-live="polite">
                @forelse ($cart as $i => $line)
                    <li class="py-2" wire:key="line-{{ $i }}-{{ $line['item'] }}">
                        <div class="flex items-center gap-2">
                            <button type="button" class="min-w-0 flex-1 text-start" wire:click="$set('noteLine', {{ $noteLine === $i ? 'null' : $i }})" aria-label="{{ __('Note for :item', ['item' => $line['name']]) }}">
                                <span class="block truncate font-semibold">{{ $line['name'] }}</span>
                                @if ($line['options'] !== [])<span class="block truncate text-sm text-ink-soft">{{ implode(', ', $line['options']) }}</span>@endif
                                @if ($line['notes'] !== '')<span class="block truncate text-sm text-accent-ink">“{{ $line['notes'] }}”</span>@endif
                            </button>
                            <span class="flex items-center rounded-full border border-line">
                                <button type="button" class="grid size-11 place-items-center" wire:click="quantity({{ $i }}, -1)" aria-label="{{ __('One less :item', ['item' => $line['name']]) }}"><x-ui.icon name="minus" class="size-4" /></button>
                                <span class="w-6 text-center font-semibold tabular-nums">{{ $line['quantity'] }}</span>
                                <button type="button" class="grid size-11 place-items-center" wire:click="quantity({{ $i }}, 1)" aria-label="{{ __('One more :item', ['item' => $line['name']]) }}"><x-ui.icon name="plus" class="size-4" /></button>
                            </span>
                            <span class="w-20 text-end font-semibold tabular-nums">{{ $money($line['unit'] * $line['quantity']) }}</span>
                            <button type="button" class="grid size-11 place-items-center rounded-full text-danger hover:bg-danger-soft" wire:click="remove({{ $i }})" aria-label="{{ __('Remove :item', ['item' => $line['name']]) }}"><x-ui.icon name="trash-2" class="size-4" /></button>
                        </div>
                        @if ($noteLine === $i)
                            <input type="text" wire:model.blur="cart.{{ $i }}.notes" class="input mt-2 min-h-11 w-full" maxlength="120" placeholder="{{ __('Note for the kitchen') }}" autofocus>
                        @endif
                    </li>
                @empty
                    <li class="grid h-full place-items-center py-10 text-center text-ink-soft">
                        <div><x-scenes.orders class="mx-auto h-28" /><p class="mt-3">{{ __('No items in the order.') }}</p></div>
                    </li>
                @endforelse
            </ul>

            <div class="grid grid-cols-2 gap-2">
                <button type="button" class="btn btn-quiet min-h-11" x-on:click="modal = 'details'"><x-ui.icon name="clipboard-list" class="size-4" />{{ __('Order details') }}</button>
                <button type="button" class="btn btn-quiet min-h-11 whitespace-nowrap" x-on:click="modal = 'discount'" @disabled(! $growth)><x-ui.icon name="badge-percent" class="size-4 shrink-0" />{{ __('Discount / Voucher') }}</button>
            </div>
            @error('tableId')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            @error('lines')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            @error('cart')<p class="text-danger" role="alert">{{ $message }}</p>@enderror

            @php($off2 = $this->preview())
            <details class="rounded-xl bg-sunken p-3">
                <summary class="flex cursor-pointer list-none items-center justify-between"><span>{{ __('Subtotal') }} @if ($table = $this->selectedTable())<span class="text-ink-soft">· {{ __('Table :name', ['name' => $table->name]) }}</span>@endif</span><span class="tabular-nums">{{ $money($this->cartTotal()) }}</span></summary>
                @if ($off2 > 0)<p class="mt-1 flex justify-between text-sm"><span>{{ __('Discounts') }}</span><span class="tabular-nums">−{{ $money($off2) }}</span></p>@endif
                @if (($gst = $this->taxPreview()) > 0)<p class="mt-1 flex justify-between text-sm text-ink-soft"><span>{{ __('Includes GST') }}</span><span class="tabular-nums">{{ $money($gst) }}</span></p>@endif
            </details>
            <p class="flex items-baseline justify-between px-1"><span class="font-semibold">{{ __('Total') }}</span><span class="text-3xl font-extrabold text-primary-ink tabular-nums">{{ $money($this->cartTotal() - $off2) }}</span></p>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-danger btn-small min-h-11" wire:click="cancelOrder" @disabled($cart === [])>{{ __('Cancel order') }}</button>
                <button type="button" class="btn btn-quiet btn-small min-h-11" wire:click="hold" @disabled($cart === [])>{{ __('Hold order') }}</button>
                <button type="button" class="btn min-h-12 flex-1 whitespace-nowrap border border-primary bg-primary-soft text-on-primary-soft" wire:click="send" wire:loading.attr="disabled" @disabled($cart === [])>{{ __('Send to kitchen') }} <kbd class="hidden text-xs opacity-75 2xl:inline">F4</kbd></button>
                <button type="button" class="btn btn-primary min-h-14 flex-1 whitespace-nowrap text-lg" wire:click="startPayment" wire:loading.attr="disabled" @disabled($cart === [])>{{ __('Pay & Fire') }} <kbd class="hidden text-xs opacity-75 2xl:inline">F2</kbd></button>
            </div>
        @endif
    </section>

    {{-- 3. Tables, orders, cash --}}
    <section class="min-h-0 min-w-0 flex-col gap-3 lg:flex" :class="tab === 'tables' ? 'flex' : 'hidden'" aria-label="{{ __('Tables and orders') }}">
        {{-- Cash movement is only for staff who may move cash (not waiters). --}}
        @php($tableTabs = array_merge(['tables' => __('Tables'), 'orders' => __('Orders')], (auth()->user()?->can('cash.move') ? ['cash' => __('Cash movement')] : [])))
        <div @class(['grid gap-2', 'grid-cols-3' => count($tableTabs) === 3, 'grid-cols-2' => count($tableTabs) === 2]) role="tablist">
            @foreach ($tableTabs as $key => $label)
                <button type="button" role="tab" class="{{ $tile }}" x-on:click="tableTab = '{{ $key }}'" :class="tableTab === '{{ $key }}' ? '{{ $on }}' : '{{ $off }}'" :aria-selected="tableTab === '{{ $key }}'">
                    {{ $label }}@if ($key === 'orders') ({{ $this->openOrders()->count() + count($this->held()) }})@endif
                </button>
            @endforeach
        </div>

        <div x-show="tableTab === 'tables'" class="flex min-h-0 flex-1 flex-col gap-3">
            <div class="flex gap-2">
                <select wire:model.live="zoneId" class="input min-h-11 flex-1" aria-label="{{ __('Zone') }}"><option value="">{{ __('All zones') }}</option>@foreach ($this->zones() as $zone)<option value="{{ $zone->id }}">{{ $zone->name }}@if ($zone->floor) · {{ $zone->floor->name }}@endif</option>@endforeach</select>
                <button type="button" class="btn btn-quiet btn-icon min-h-11 min-w-11" wire:click="$set('tableView', '{{ $tableView === 'grid' ? 'list' : 'grid' }}')" aria-label="{{ $tableView === 'grid' ? __('Show as a list') : __('Show as a grid') }}">
                    <x-ui.icon :name="$tableView === 'grid' ? 'list' : 'layout-grid'" class="size-5" />
                </button>
            </div>
            @if ($this->newUi())
                <details class="rounded-xl border border-line p-2">
                    <summary class="min-h-11 cursor-pointer font-medium">{{ __('Merge tables') }}</summary>
                    <div class="mt-2 grid gap-2">
                        <div class="flex flex-wrap gap-2">
                            @foreach ($this->tables() as $t)
                                <label @class(['flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3', 'border-primary bg-primary-soft' => in_array($t->id, $mergePick, true), 'border-line' => ! in_array($t->id, $mergePick, true)])><input type="checkbox" class="sr-only" wire:model.live="mergePick" value="{{ $t->id }}">{{ $t->name }}</label>
                            @endforeach
                        </div>
                        @error('mergePick')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                        <button type="button" class="btn btn-primary min-h-11" wire:click="mergeTables" @disabled(count($mergePick) < 2)>{{ __('Merge :n tables', ['n' => count($mergePick)]) }}</button>
                        @foreach (\App\Models\TableMerge::query()->where('branch_id', $this->branch()?->id)->whereNull('ended_at')->with('primaryTable')->get() as $tm)
                            <div class="flex items-center justify-between gap-2 rounded-lg bg-sunken px-3 py-2 text-sm"><span>{{ __('Merged into :name', ['name' => $tm->primaryTable?->name]) }}</span><button type="button" class="btn btn-quiet btn-small" wire:click="unmergeTables({{ $tm->primary_table_id }})">{{ __('Unmerge') }}</button></div>
                        @endforeach
                    </div>
                </details>
            @endif
            @php($merged = $this->mergedTableIds())
            <div @class(['grid min-h-0 flex-1 auto-rows-min gap-2 overflow-y-auto pe-1', 'grid-cols-2 xl:grid-cols-3' => $tableView === 'grid', 'grid-cols-1' => $tableView === 'list'])>
                @foreach ($this->tables() as $t)
                    @php($state = in_array($t->id, $merged, true) ? 'merged' : $t->status->value)
                    @php($pill = ['available' => 'bg-primary-soft text-on-primary-soft', 'occupied' => 'bg-danger-soft text-on-danger-soft', 'reserved' => 'bg-accent-soft text-on-accent-soft', 'merged' => 'bg-sunken text-ink'][$state] ?? 'bg-sunken text-ink-soft')
                    <button type="button" wire:click="tapTable({{ $t->id }})" @class(['flex gap-3 rounded-2xl border bg-card p-3 text-start transition', 'border-primary ring-2 ring-primary' => $tableId === $t->id, 'border-line hover:border-line-strong' => $tableId !== $t->id, 'flex-col' => $tableView === 'grid', 'items-center' => $tableView === 'list'])>
                        <span class="flex items-center gap-2"><x-ui.icon name="armchair" class="size-5 text-ink-soft" /><span class="font-bold">{{ $t->name }}</span><span class="text-sm text-ink-soft">· {{ $t->seats }}</span></span>
                        <span class="text-sm text-ink-soft">{{ $t->diningArea?->name ?? '—' }}@if ($t->diningArea?->floor) · {{ $t->diningArea->floor->name }}@endif</span>
                        <span class="{{ $pill }} w-fit rounded-full px-2 py-0.5 text-xs font-semibold {{ $tableView === 'list' ? 'ms-auto' : '' }}">{{ ['available' => __('Available'), 'occupied' => __('Occupied'), 'reserved' => __('Reserved'), 'merged' => __('Merged'), 'out_of_service' => __('Out of service')][$state] ?? $state }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        <div x-show="tableTab === 'orders'" x-cloak class="grid min-h-0 flex-1 auto-rows-min gap-2 overflow-y-auto pe-1">
            <label class="relative block"><x-ui.icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-ink-soft" />
                <input type="search" wire:model.live.debounce.300ms="orderSearch" class="input min-h-11 w-full ps-10" placeholder="{{ __('Find by number, name or table') }}"></label>
            @foreach ($this->held() as $id => $h)
                <button type="button" wire:click="resume('{{ $id }}')" class="flex items-center justify-between gap-2 rounded-2xl border border-dashed border-line-strong bg-card p-3 text-start">
                    <span><span class="font-bold">{{ $h['label'] }}</span><span class="block text-sm text-ink-soft">{{ __('Held at :time', ['time' => $h['at']]) }}</span></span>
                    <span class="tabular-nums">{{ $money($h['total']) }}</span>
                </button>
            @endforeach
            @forelse ($this->openOrders() as $open)
                @php($incoming = $this->newUi() && $open->status->value === 'new' && in_array($open->channel?->value, ['website', 'table_qr', 'api'], true))
                <div @class(['rounded-2xl border bg-card', 'border-accent' => $incoming, 'border-primary ring-2 ring-primary' => $orderId === $open->id, 'border-line' => ! $incoming && $orderId !== $open->id])>
                    <button type="button" wire:click="selectOrder({{ $open->id }})" class="flex w-full items-center justify-between gap-2 p-3 text-start">
                        <span>@if ($incoming)<span class="pill me-1" style="background:var(--color-accent-soft)">{{ __('New online') }}</span>@endif<span class="font-bold">#{{ str_pad((string) $open->daily_number, 2, '0', STR_PAD_LEFT) }}</span> · {{ $open->table_name ? __('Table :name', ['name' => $open->table_name]) : __(ucfirst(str_replace('_', ' ', $open->type->value))) }}
                            <span class="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-ink-soft">
                                <span>{{ \App\Support\Branches\LocalTime::of($open->placed_at)?->format('H:i') }}</span>
                                {{-- Kitchen status: a neutral outline chip so it's never confused with money. --}}
                                <span class="inline-flex items-center rounded-full border border-line px-2 py-0.5 text-xs text-ink-soft">{{ __(ucfirst(str_replace('_', ' ', $open->status->value))) }}</span>
                                {{-- Payment tag from the single source of truth (Order::paymentState). --}}
                                <x-payment-tag :order="$open" />
                            </span></span>
                        <span class="font-semibold tabular-nums">{{ $money($open->total_minor) }}</span>
                    </button>
                    @if ($incoming)
                        <div class="flex gap-2 border-t border-line p-2">
                            <button type="button" class="btn btn-primary btn-small min-h-11 flex-1" x-on:click="$wire.acceptOrder({{ $open->id }}, parseInt(prompt('{{ __('Prep time (minutes)?') }}', '15')) || 15)">{{ __('Accept') }}</button>
                            <button type="button" class="btn btn-danger btn-small min-h-11 flex-1" x-on:click="const r = prompt('{{ __('Reason for rejecting?') }}'); if (r) $wire.rejectOrder({{ $open->id }}, r)">{{ __('Reject') }}</button>
                        </div>
                    @endif
                </div>
            @empty
                @if (trim($orderSearch) !== '')
                    <p class="p-6 text-center text-ink-soft">{{ __('No orders match “:term”.', ['term' => $orderSearch]) }}</p>
                @elseif ($this->held() === [])
                    <p class="p-6 text-center text-ink-soft">{{ __('No open orders.') }}</p>
                @endif
            @endforelse
        </div>

        <form x-show="tableTab === 'cash'" x-cloak wire:submit="moveCash" class="grid content-start gap-3">
            <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="{{ __('Direction') }}">
                @foreach (['in' => __('Put in'), 'out' => __('Take out')] as $value => $label)
                    <label @class([$tile, 'cursor-pointer', $on => $cashType === $value, $off => $cashType !== $value])><input type="radio" class="sr-only" wire:model.live="cashType" value="{{ $value }}">{{ $label }}</label>
                @endforeach
            </div>
            <label class="grid gap-1"><span class="font-medium">{{ __('Amount') }}</span><input type="number" step="0.01" min="0" wire:model="cashAmount" class="input min-h-11" required></label>
            <label class="grid gap-1"><span class="font-medium">{{ __('Reason') }}</span><select wire:model="cashReason" class="input min-h-11"><option value="">{{ __('Choose…') }}</option>@foreach ($this->cashReasons() as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>
            <label class="grid gap-1"><span class="font-medium">{{ __('Note') }}</span><input type="text" wire:model="cashNote" class="input min-h-11" maxlength="200"></label>
            @error('cashAmount')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            @error('amount')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            @can('cash.move')<button type="submit" class="btn btn-primary min-h-12">{{ __('Record cash') }}</button>@endcan
            @if ($this->newUi() && ($moves = $this->cashMovements())->isNotEmpty())
                <div class="grid gap-1 rounded-xl bg-sunken p-3">
                    <h3 class="font-semibold">{{ __('This session') }}</h3>
                    @foreach ($moves as $m)
                        <div class="flex items-baseline justify-between gap-2 text-sm"><span>{{ $m->type === 'in' ? '+' : '−' }}{{ $money($m->amount_minor) }}@if ($m->reason) · {{ $m->reason->label }}@endif@if ($m->note) · <span class="text-ink-soft">{{ $m->note }}</span>@endif</span><span class="text-ink-soft tabular-nums">{{ \App\Support\Branches\LocalTime::of($m->created_at)?->format('H:i') }}</span></div>
                    @endforeach
                </div>
            @endif
        </form>

        <div class="grid grid-cols-2 gap-2">
            <button type="button" class="{{ $tile }} {{ $off }} grid-flow-col gap-2" x-on:click="modal = 'table'" @disabled($tableId === null)><x-ui.icon name="info" class="size-4" />{{ __('Table details') }}</button>
            <button type="button" class="{{ $tile }} {{ $off }} grid-flow-col gap-2" x-on:click="modal = 'details'"><x-ui.icon name="user-check" class="size-4" />{{ __('Assign waiter') }}</button>
            @if (auth()->user()?->can('cash.move'))
                <button type="button" class="{{ $tile }} {{ $off }} grid-flow-col gap-2" x-on:click="tableTab = 'cash'"><x-ui.icon name="arrow-left-right" class="size-4" />{{ __('Cash movement') }}</button>
            @endif
            <a href="{{ \App\Filament\Restaurant\Pages\CustomerDisplay::getUrl(['register' => $registerId]) }}" target="customer-display" class="{{ $tile }} {{ $off }} grid-flow-col gap-2"><x-ui.icon name="monitor" class="size-4" />{{ __('Customer display') }}</a>
        </div>
    </section>
</div>
