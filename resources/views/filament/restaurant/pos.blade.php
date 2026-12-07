@php
    $money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m);
    $operator = $this->operator();
    $session = $this->posSession();
    $user = auth()->user();
    $growth = \App\Filament\Restaurant\RestaurantResource::moduleOn('growth');
    $home = \App\Filament\Restaurant\Pages\Hub::canAccess() ? \App\Filament\Restaurant\Pages\Hub::getUrl() : url('manage/'.tenant()->slug);
    $tile = 'grid min-h-11 place-items-center rounded-xl border px-3 text-sm font-semibold transition';
    $on = 'border-primary bg-primary text-on-primary';
    $off = 'border-line bg-card text-ink hover:border-line-strong';
@endphp
<div
    class="pos flex h-dvh flex-col bg-paper text-ink"
    x-data="{ tab: 'menu', modal: null, tableTab: @entangle('rightTab').live }"
    x-on:pos-show.window="tab = $event.detail.tab"
    x-on:open-pos-modal.window="modal = $event.detail.id"
    x-on:close-pos-modal.window="modal = null"
    x-on:keydown.window="
        const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName);
        if ($event.key === '/' && ! typing) { $event.preventDefault(); $refs.search?.focus(); }
        if ($event.key === 'F2') { $event.preventDefault(); $wire.startPayment(); }
        if ($event.key === 'Escape') { modal = null; $wire.set('editingItem', null); $wire.set('noteLine', null); }
    "
>
    {{-- Top bar --}}
    <header class="flex flex-wrap items-center gap-3 border-b border-line bg-card px-4 py-2">
        <a href="{{ $home }}" class="flex min-h-11 items-center gap-2 font-bold" aria-label="{{ __('Back to the dashboard') }}">
            <x-brand.mark class="size-8" /><span class="hidden sm:inline">{{ tenant()->name }}</span>
        </a>
        @if ($this->menus()->count() > 1)
            <label class="flex items-center gap-2"><span class="sr-only">{{ __('Menu') }}</span>
                <select wire:model.live="menuId" class="input min-h-11"><option value="">{{ __('All menus') }}</option>@foreach ($this->menus() as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select>
            </label>
        @endif
        <label class="flex items-center gap-2"><span class="sr-only">{{ __('Register') }}</span>
            <select wire:model.live="registerId" class="input min-h-11">@foreach ($this->registerOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
        </label>
        <div class="ms-auto flex items-center gap-2">
            @if ($operator)
                <span class="pill hidden md:inline-flex">{{ __('Serving: :name', ['name' => $operator->name]) }}</span>
                <button type="button" class="btn btn-quiet min-h-11" wire:click="signOut">{{ __('Switch staff') }}</button>
            @endif
            <button type="button" class="btn btn-quiet btn-icon relative min-h-11 min-w-11" x-on:click="$dispatch('open-modal', { id: 'database-notifications' })" aria-label="{{ __('Notifications') }}">
                <x-ui.icon name="bell" class="size-5" />
                @if (($unread = $this->unreadNotifications()) > 0)<span class="absolute -end-1 -top-1 grid size-5 place-items-center rounded-full bg-danger text-xs text-on-danger">{{ $unread }}</span>@endif
            </button>
            <button type="button" class="btn btn-quiet btn-icon min-h-11 min-w-11" aria-label="{{ __('Full screen') }}"
                x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()">
                <x-ui.icon name="maximize" class="size-5" />
            </button>
            <span class="grid size-10 place-items-center rounded-full bg-primary-soft font-bold text-on-primary-soft" title="{{ $user?->name }}" aria-label="{{ $user?->name }}">{{ \Illuminate\Support\Str::of((string) $user?->name)->explode(' ')->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}</span>
        </div>
    </header>

    @if ($this->register() === null)
        <div class="m-6"><x-ui.alert tone="accent">{{ __('Add a register under Operations → Registers to start selling.') }}</x-ui.alert></div>
    @elseif ($operator === null)
        {{-- Tap your tile, then your PIN. PINs may be shared, so the screen never says whose PIN it is. --}}
        <section class="m-auto w-full max-w-2xl p-6" aria-labelledby="who">
            <h1 id="who" class="text-2xl font-extrabold">{{ __('Who is serving?') }}</h1>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                @forelse ($this->staff() as $person)
                    <button type="button" wire:click="pickStaff({{ $person->id }})" @class([$tile, 'min-h-16', $on => $pinUserId === $person->id, $off => $pinUserId !== $person->id]) aria-pressed="{{ $pinUserId === $person->id ? 'true' : 'false' }}">{{ $person->name }}</button>
                @empty
                    <p class="text-ink-soft">{{ __('Nobody has a POS PIN yet. Set one under Administration → Staff.') }}</p>
                @endforelse
            </div>
            @if ($pinUserId)
                <form wire:submit="signIn" class="mt-6 flex flex-wrap items-end gap-3">
                    <label class="grid gap-1"><span class="font-medium">{{ __('PIN') }}</span>
                        <input type="password" inputmode="numeric" autocomplete="off" maxlength="6" wire:model="pin" class="input min-h-12 text-xl tracking-widest" autofocus>
                    </label>
                    <button type="submit" class="btn btn-primary min-h-12">{{ __('Sign in') }}</button>
                </form>
                @error('pin')<p class="mt-2 text-danger" role="alert">{{ $message }}</p>@enderror
            @endif
        </section>
    @elseif ($session === null)
        <section class="m-auto w-full max-w-md p-6" aria-labelledby="open-reg">
            <h1 id="open-reg" class="text-2xl font-extrabold">{{ __('This register is closed') }}</h1>
            <form wire:submit="openRegister" class="mt-4 flex flex-wrap items-end gap-3">
                <label class="grid gap-1"><span class="font-medium">{{ __('Opening float') }}</span><input type="number" step="0.01" min="0" wire:model="float" class="input min-h-12"></label>
                <button type="submit" class="btn btn-primary min-h-12">{{ __('Open register') }}</button>
            </form>
        </section>
    @else
        {{-- Below 1024px the three columns become tabs. --}}
        <nav class="grid grid-cols-3 gap-2 border-b border-line bg-card p-2 lg:hidden" aria-label="{{ __('POS sections') }}">
            @foreach (['menu' => __('Menu'), 'order' => __('Order'), 'tables' => __('Tables')] as $key => $label)
                <button type="button" class="{{ $tile }}" x-on:click="tab = '{{ $key }}'" :class="tab === '{{ $key }}' ? '{{ $on }}' : '{{ $off }}'" :aria-pressed="tab === '{{ $key }}'">
                    {{ $label }} @if ($key === 'order' && $cart !== [])<span class="ms-1">({{ array_sum(array_column($cart, 'quantity')) }})</span>@endif
                </button>
            @endforeach
        </nav>

        <div class="grid min-h-0 flex-1 gap-3 p-3 lg:grid-cols-[33fr_34fr_33fr]">
            {{-- 1. Menu --}}
            <section class="min-h-0 flex-col gap-3 lg:flex" :class="tab === 'menu' ? 'flex' : 'hidden'" aria-label="{{ __('Menu') }}">
                <label class="relative block">
                    <span class="sr-only">{{ __('Search the menu') }}</span>
                    <x-ui.icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-5 -translate-y-1/2 text-ink-soft" />
                    <input type="search" x-ref="search" wire:model.live.debounce.250ms="search" class="input min-h-12 w-full ps-10" placeholder="{{ __('Search dishes (press /)') }}">
                </label>
                <div class="flex gap-2 overflow-x-auto pb-1" role="tablist" aria-label="{{ __('Categories') }}">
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
                        <button type="button" wire:click="add({{ $product->id }})" @disabled($soldOut)
                            class="group relative grid content-start gap-2 rounded-2xl border border-line bg-card p-2 text-start transition hover:border-primary disabled:cursor-not-allowed disabled:opacity-45"
                            aria-label="{{ $soldOut ? __(':item, sold out', ['item' => $product->name]) : __('Add :item', ['item' => $product->name]) }}">
                            <span class="grid aspect-[4/3] place-items-center overflow-hidden rounded-xl bg-sunken">
                                @if ($photo)<img src="{{ $photo }}" alt="" class="size-full object-cover" loading="lazy">@else<x-ui.icon name="utensils" class="size-8 text-ink-soft" />@endif
                            </span>
                            <span class="line-clamp-2 min-h-10 font-semibold leading-tight">{{ $product->name }}</span>
                            <span class="flex items-center justify-between gap-2">
                                <span class="font-bold text-primary-ink tabular-nums">{{ $money($product->price_minor) }}</span>
                                @if ($soldOut)
                                    <span class="pill">{{ __('Sold out') }}</span>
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
            <section class="min-h-0 flex-col gap-3 rounded-2xl border border-line bg-card p-3 lg:flex" :class="tab === 'order' ? 'flex' : 'hidden'" aria-label="{{ __('Current order') }}">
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
                                <li class="flex justify-between gap-3 py-2"><span>{{ $item->quantity }} × {{ $item->name }}@foreach ($item->addons as $a)<span class="block text-sm text-ink-soft">+ {{ $a->name }}</span>@endforeach</span><span class="tabular-nums">{{ $money($item->total_minor) }}</span></li>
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
                        <p class="flex justify-between text-2xl font-extrabold text-primary-ink"><span>{{ $loaded->total_minor - $this->due($loaded) > 0 && $this->due($loaded) > 0 ? __('Balance due') : __('Due') }}</span><span class="tabular-nums">{{ $money($this->due($loaded)) }}</span></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @can('orders.cancel')<button type="button" class="btn btn-danger btn-small min-h-11" x-on:click="modal = 'cancel'">{{ __('Cancel order') }}</button>@endcan
                        <button type="button" class="btn btn-primary ms-auto min-h-14 flex-1 text-lg" wire:click="startPayment" @disabled($this->due($loaded) === 0)>{{ $loaded->total_minor - $this->due($loaded) > 0 && $this->due($loaded) > 0 ? __('Pay balance due') : __('Pay') }} · {{ $money($this->due($loaded)) }}</button>
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4" role="radiogroup" aria-label="{{ __('Order type') }}">
                        @foreach (['dine_in' => ['armchair', __('Dine in')], 'pickup' => ['shopping-bag', __('Pickup')], 'delivery' => ['bike', __('Delivery')], 'collection' => ['clock', __('Collection')]] as $value => [$icon, $label])
                            <label @class([$tile, 'cursor-pointer grid-flow-col gap-2', $on => $orderType === $value, $off => $orderType !== $value])>
                                <input type="radio" class="sr-only" wire:model.live="orderType" value="{{ $value }}"><x-ui.icon :name="$icon" class="size-4" />{{ $label }}
                            </label>
                        @endforeach
                    </div>
                    @if ($orderType === 'collection')
                        <label class="flex items-center gap-2"><span class="font-medium">{{ __('Pickup time') }}</span><input type="datetime-local" wire:model="pickupAt" class="input min-h-11 flex-1"></label>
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
                                <div><x-scenes.orders class="mx-auto h-28" /><p class="mt-3">{{ __('No items yet – tap dishes to start the order.') }}</p></div>
                            </li>
                        @endforelse
                    </ul>

                    <div class="grid grid-cols-2 gap-2">
                        <button type="button" class="btn btn-quiet min-h-11" x-on:click="modal = 'details'"><x-ui.icon name="clipboard-list" class="size-4" />{{ __('Order details') }}</button>
                        <button type="button" class="btn btn-quiet min-h-11" x-on:click="modal = 'discount'" @disabled(! $growth)><x-ui.icon name="badge-percent" class="size-4" />{{ __('Discount / Voucher') }}</button>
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
                        <button type="button" class="btn min-h-12 flex-1 border border-primary bg-primary-soft text-on-primary-soft" wire:click="send" wire:loading.attr="disabled" @disabled($cart === [])>{{ __('Send to kitchen') }}</button>
                        <button type="button" class="btn btn-primary min-h-14 flex-1 text-lg" wire:click="startPayment" wire:loading.attr="disabled" @disabled($cart === [])>{{ __('Pay') }} <kbd class="hidden text-xs opacity-75 xl:inline">F2</kbd></button>
                    </div>
                @endif
            </section>

            {{-- 3. Tables, orders, cash --}}
            <section class="min-h-0 flex-col gap-3 lg:flex" :class="tab === 'tables' ? 'flex' : 'hidden'" aria-label="{{ __('Tables and orders') }}">
                <div class="grid grid-cols-3 gap-2" role="tablist">
                    @foreach (['tables' => __('Tables'), 'orders' => __('Orders'), 'cash' => __('Cash movement')] as $key => $label)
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
                    @foreach ($this->held() as $id => $h)
                        <button type="button" wire:click="resume('{{ $id }}')" class="flex items-center justify-between gap-2 rounded-2xl border border-dashed border-line-strong bg-card p-3 text-start">
                            <span><span class="font-bold">{{ $h['label'] }}</span><span class="block text-sm text-ink-soft">{{ __('Held at :time', ['time' => $h['at']]) }}</span></span>
                            <span class="tabular-nums">{{ $money($h['total']) }}</span>
                        </button>
                    @endforeach
                    @forelse ($this->openOrders() as $open)
                        <button type="button" wire:click="selectOrder({{ $open->id }})" @class(['flex items-center justify-between gap-2 rounded-2xl border bg-card p-3 text-start', 'border-primary ring-2 ring-primary' => $orderId === $open->id, 'border-line' => $orderId !== $open->id])>
                            <span><span class="font-bold">#{{ str_pad((string) $open->daily_number, 2, '0', STR_PAD_LEFT) }}</span> · {{ $open->table_name ? __('Table :name', ['name' => $open->table_name]) : __(ucfirst(str_replace('_', ' ', $open->type->value))) }}
                                <span class="block text-sm text-ink-soft">{{ \App\Support\Branches\LocalTime::of($open->placed_at)?->format('H:i') }} · {{ __(ucfirst(str_replace('_', ' ', $open->status->value))) }}@if ($open->payments()->exists()) · <strong class="text-danger">{{ __('Balance due') }}</strong>@endif</span></span>
                            <span class="font-semibold tabular-nums">{{ $money($open->total_minor) }}</span>
                        </button>
                    @empty
                        @if ($this->held() === [])<p class="p-6 text-center text-ink-soft">{{ __('No open orders.') }}</p>@endif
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
                </form>

                <div class="grid grid-cols-2 gap-2">
                    <button type="button" class="{{ $tile }} {{ $off }} grid-flow-col gap-2" x-on:click="modal = 'table'" @disabled($tableId === null)><x-ui.icon name="info" class="size-4" />{{ __('Table details') }}</button>
                    <button type="button" class="{{ $tile }} {{ $off }} grid-flow-col gap-2" x-on:click="modal = 'details'"><x-ui.icon name="user-check" class="size-4" />{{ __('Assign waiter') }}</button>
                    <button type="button" class="{{ $tile }} {{ $off }} grid-flow-col gap-2" x-on:click="tableTab = 'cash'"><x-ui.icon name="arrow-left-right" class="size-4" />{{ __('Cash movement') }}</button>
                    <a href="{{ \App\Filament\Restaurant\Pages\CustomerDisplay::getUrl(['register' => $registerId]) }}" target="customer-display" class="{{ $tile }} {{ $off }} grid-flow-col gap-2"><x-ui.icon name="monitor" class="size-4" />{{ __('Customer display') }}</a>
                </div>
            </section>
        </div>
    @endif

    {{-- Options --}}
    @if ($editing = $this->editing())
        <div class="fixed inset-0 z-40 grid place-items-center bg-ink/40 p-4" role="dialog" aria-modal="true" aria-labelledby="opt-title" wire:key="options-{{ $editing->id }}">
            <form wire:submit="confirmItem" class="grid max-h-[90dvh] w-full max-w-lg grid-rows-[auto_1fr_auto] overflow-hidden rounded-3xl bg-card">
                <header class="flex items-center gap-3 border-b border-line p-4">
                    <span class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-sunken">@if ($p = $editing->getFirstMediaUrl('photo'))<img src="{{ $p }}" alt="" class="size-full object-cover">@else<x-ui.icon name="utensils" class="size-6 text-ink-soft" />@endif</span>
                    <div><h2 id="opt-title" class="text-xl font-bold">{{ $editing->name }}</h2><p class="font-bold text-primary-ink">{{ $money($editing->price_minor) }}</p></div>
                </header>
                <div class="grid content-start gap-5 overflow-y-auto p-4">
                    @if ($editing->variations->where('is_active', true)->isNotEmpty())
                        <fieldset class="grid gap-2"><legend class="mb-2 flex w-full justify-between font-bold">{{ __('Size') }} <span class="pill">{{ __('Required') }}</span></legend>
                            @foreach ($editing->variations->where('is_active', true) as $variation)
                                <label @class(['flex min-h-12 cursor-pointer items-center justify-between rounded-xl border px-3', 'border-primary bg-primary-soft' => $editingVariation === $variation->id, 'border-line' => $editingVariation !== $variation->id])>
                                    <span class="flex items-center gap-2"><input type="radio" wire:model.live="editingVariation" value="{{ $variation->id }}">{{ $variation->name }}</span><span class="tabular-nums">{{ $money($variation->price_minor) }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                    @endif
                    @foreach ($editing->addonGroups as $group)
                        <fieldset class="grid gap-2">
                            <legend class="mb-2 flex w-full justify-between font-bold">{{ $group->name }}
                                <span class="pill">{{ $group->min_select > 0 ? __('Required') : __('Optional') }}@if ($group->max_select > 1) · {{ __('up to :n', ['n' => $group->max_select]) }}@endif</span></legend>
                            @foreach ($group->addons->where('is_active', true) as $addon)
                                @php($checked = $group->max_select === 1 ? (int) ($editingAddons['g'.$group->id] ?? 0) === $addon->id : ! empty($editingAddons[$addon->id]))
                                <label @class(['flex min-h-12 cursor-pointer items-center justify-between rounded-xl border px-3', 'border-primary bg-primary-soft' => $checked, 'border-line' => ! $checked])>
                                    <span class="flex items-center gap-2">
                                        @if ($group->max_select === 1)<input type="radio" wire:model.live="editingAddons.g{{ $group->id }}" value="{{ $addon->id }}">@else<input type="checkbox" wire:model.live="editingAddons.{{ $addon->id }}">@endif
                                        {{ $addon->name }}
                                    </span>
                                    @if ($addon->price_minor)<span class="tabular-nums">+{{ $money($addon->price_minor) }}</span>@endif
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    @error('editingAddons')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                </div>
                <footer class="flex gap-2 border-t border-line p-4">
                    <button type="button" class="btn btn-quiet min-h-12 flex-1" wire:click="$set('editingItem', null)">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-primary min-h-12 flex-1">{{ __('Add to order') }}</button>
                </footer>
            </form>
        </div>
    @endif

    {{-- Order details --}}
    <div x-show="modal === 'details'" x-cloak class="fixed inset-0 z-40 grid place-items-center bg-ink/40 p-4" role="dialog" aria-modal="true" aria-labelledby="details-title">
        <div class="grid w-full max-w-md gap-4 rounded-3xl bg-card p-5" x-on:click.outside="modal = null">
            <h2 id="details-title" class="text-xl font-bold">{{ __('Order details') }}</h2>
            @if ($orderType === 'dine_in')
                <label class="grid gap-1"><span class="font-medium">{{ __('Table') }}</span>
                    <select wire:model.live="tableId" class="input min-h-11"><option value="">{{ __('Choose…') }}</option>@foreach ($this->tables() as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></label>
            @endif
            <label class="grid gap-1"><span class="font-medium">{{ __('Customer name') }}</span><input type="text" wire:model="customerName" class="input min-h-11" maxlength="80"></label>
            <label class="grid gap-1"><span class="font-medium">{{ __('Waiter') }}</span><select wire:model="waiterId" class="input min-h-11"><option value="">{{ __('None') }}</option>@foreach ($this->staffOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
            <label class="grid gap-1"><span class="font-medium">{{ __('Guests') }}</span><input type="number" min="0" max="99" wire:model="guests" class="input min-h-11"></label>
            <label class="grid gap-1"><span class="font-medium">{{ __('Order note') }}</span><textarea wire:model="orderNote" class="input" rows="2" maxlength="200"></textarea></label>
            <button type="button" class="btn btn-primary min-h-12" x-on:click="modal = null">{{ __('Done') }}</button>
        </div>
    </div>

    {{-- Discount and voucher --}}
    @if ($growth)
        <div x-show="modal === 'discount'" x-cloak class="fixed inset-0 z-40 grid place-items-center bg-ink/40 p-4" role="dialog" aria-modal="true" aria-labelledby="disc-title">
            <div class="grid w-full max-w-md gap-4 rounded-3xl bg-card p-5" x-on:click.outside="modal = null">
                <h2 id="disc-title" class="text-xl font-bold">{{ __('Discount / Voucher') }}</h2>
                @if ($this->manualDiscounts() !== [])
                    <label class="grid gap-1"><span class="font-medium">{{ __('Discount') }}</span>
                        <select wire:model.live="manualDiscountId" class="input min-h-11"><option value="">{{ __('None') }}</option>@foreach ($this->manualDiscounts() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
                @endif
                <label class="grid gap-1"><span class="font-medium">{{ __('Voucher code') }}</span><input type="text" wire:model.live.debounce.500ms="code" class="input min-h-11 uppercase" maxlength="40"></label>
                @if ($this->customer() !== null)
                    @if ($this->gifts() !== [])
                        <label class="grid gap-1"><span class="font-medium">{{ __('Use a gift') }}</span>
                            <select wire:model.live="giftId" class="input min-h-11"><option value="">{{ __('None') }}</option>@foreach ($this->gifts() as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>
                    @endif
                    @if ($this->rewards() !== [])
                        <div class="flex items-end gap-2"><label class="grid flex-1 gap-1"><span class="font-medium">{{ __('Redeem points for') }}</span>
                            <select wire:model="redeemReward" class="input min-h-11"><option value="">{{ __('Choose a reward') }}</option>@foreach ($this->rewards() as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>
                            <button type="button" class="btn btn-quiet min-h-11" wire:click="redeem">{{ __('Redeem') }}</button></div>
                    @endif
                    @error('reward')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                    @error('giftId')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                @else
                    <p class="text-sm text-ink-soft">{{ __('Choose a customer to use loyalty rewards.') }}</p>
                @endif
                @error('code')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                                <p class="flex justify-between font-semibold"><span>{{ __('Discount') }}</span><span class="tabular-nums">−{{ $money($this->preview()) }}</span></p>
                <button type="button" class="btn btn-primary min-h-12" x-on:click="modal = null">{{ __('Done') }}</button>
            </div>
        </div>
    @endif

    {{-- Table details --}}
    @if ($sel = $this->selectedTable())
        <div x-show="modal === 'table'" x-cloak class="fixed inset-0 z-40 grid place-items-center bg-ink/40 p-4" role="dialog" aria-modal="true" aria-labelledby="table-title">
            <div class="grid w-full max-w-sm gap-3 rounded-3xl bg-card p-5" x-on:click.outside="modal = null">
                <h2 id="table-title" class="text-xl font-bold">{{ __('Table :name', ['name' => $sel->name]) }}</h2>
                <p>{{ trans_choice(':count seat|:count seats', $sel->seats, ['count' => $sel->seats]) }} · {{ $sel->diningArea?->name ?? '—' }}@if ($sel->diningArea?->floor) · {{ $sel->diningArea->floor->name }}@endif</p>
                <p>{{ __('Status') }}: {{ __(ucfirst(str_replace('_', ' ', $sel->status->value))) }}</p>
                <button type="button" class="btn btn-quiet min-h-12" x-on:click="modal = null">{{ __('Close') }}</button>
            </div>
        </div>
    @endif

    {{-- Cancel a sent order --}}
    <div x-show="modal === 'cancel'" x-cloak class="fixed inset-0 z-40 grid place-items-center bg-ink/40 p-4" role="dialog" aria-modal="true" aria-labelledby="cancel-title">
        <form wire:submit="cancelOrder" class="grid w-full max-w-sm gap-3 rounded-3xl bg-card p-5" x-on:click.outside="modal = null">
            <h2 id="cancel-title" class="text-xl font-bold">{{ __('Cancel this order?') }}</h2>
            <label class="grid gap-1"><span class="font-medium">{{ __('Reason') }}</span><select wire:model="cancelReason" class="input min-h-11" required><option value="">{{ __('Choose…') }}</option>@foreach ($this->cancelReasons() as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select></label>
            @error('cancelReason')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            <div class="flex gap-2"><button type="button" class="btn btn-quiet min-h-12 flex-1" x-on:click="modal = null">{{ __('Keep it') }}</button><button type="submit" class="btn btn-danger min-h-12 flex-1">{{ __('Cancel order') }}</button></div>
        </form>
    </div>

    {{-- Payment --}}
    <div x-show="modal === 'pay'" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-ink/40 p-4" role="dialog" aria-modal="true" aria-labelledby="pay-title">
        @if ($paidReference)
            <div class="grid w-full max-w-md justify-items-center gap-4 rounded-3xl bg-card p-6 text-center">
                <span class="grid size-16 place-items-center rounded-full bg-primary text-on-primary"><x-ui.icon name="check" class="size-8" /></span>
                <h2 id="pay-title" class="text-2xl font-extrabold">{{ __('Paid in full') }}</h2>
                @if ($paidChange > 0)<p class="text-lg">{{ __('Change') }}</p><p class="text-5xl font-extrabold text-primary-ink tabular-nums">{{ $money($paidChange) }}</p>@endif
                <p class="text-ink-soft">{{ $paidReference }}</p>
                <div class="flex w-full gap-2">
                    <button type="button" class="btn btn-quiet min-h-12 flex-1" x-on:click="window.print()"><x-ui.icon name="printer" class="size-4" />{{ __('Print receipt') }}</button>
                    <button type="button" class="btn btn-primary min-h-12 flex-1" wire:click="newOrder">{{ __('New order') }}</button>
                </div>
            </div>
        @elseif ($payOrder = $this->order())
            @php($due = $this->due($payOrder))
            <form wire:submit="pay" class="grid w-full max-w-md gap-4 rounded-3xl bg-card p-5" x-on:click.outside="modal = null"
                x-data="{ amount: @entangle('payAmount'), key(d) { this.amount = d === 'C' ? '' : (d === '⌫' ? String(this.amount ?? '').slice(0, -1) : String(this.amount ?? '') + d) } }">
                <div class="flex items-baseline justify-between">
                    <h2 id="pay-title" class="text-xl font-bold">{{ __('Order #:n', ['n' => $payOrder->daily_number]) }}</h2>
                    <p class="text-right"><span class="block text-sm text-ink-soft">{{ __('Due') }}</span><span class="text-3xl font-extrabold text-primary-ink tabular-nums">{{ $money($due) }}</span></p>
                </div>
                <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="{{ __('Method') }}">
                    @foreach (array_filter(['cash' => __('Cash'), 'card' => __('Card'), 'gift_card' => $growth ? __('Gift card') : null]) as $value => $label)
                        <label @class([$tile, 'cursor-pointer', $on => $payMethod === $value, $off => $payMethod !== $value])><input type="radio" class="sr-only" wire:model.live="payMethod" value="{{ $value }}">{{ $label }}</label>
                    @endforeach
                </div>
                @if ($payMethod === 'gift_card')
                    <label class="grid gap-1"><span class="font-medium">{{ __('Gift card code') }}</span><input type="text" wire:model="giftCode" class="input min-h-11 uppercase" maxlength="24"></label>
                    @error('code')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                @endif
                @if ($payMethod === 'cash')
                    <div class="flex flex-wrap gap-2">
                        @foreach ($this->quickAmounts($due) as $i => $quick)
                            <button type="button" class="btn btn-quiet min-h-11" x-on:click="amount = '{{ number_format($quick / (10 ** \App\Filament\Restaurant\Concerns\Money::decimals()), \App\Filament\Restaurant\Concerns\Money::decimals(), '.', '') }}'">{{ $i === 0 ? __('Exact') : $money($quick) }}</button>
                        @endforeach
                    </div>
                @endif
                <label class="grid gap-1"><span class="font-medium">{{ $payMethod === 'cash' ? __('Cash given') : __('Amount') }}</span>
                    <input type="text" inputmode="decimal" x-model="amount" class="input min-h-12 text-2xl font-bold tabular-nums"></label>
                <p class="text-sm text-ink-soft">{{ __('Enter less than the amount due to split the bill; pay the rest next with any method.') }}</p>
                @if ($payOrder->items->count() > 1)
                    <details class="rounded-xl border border-line p-2"><summary class="cursor-pointer font-medium">{{ __('Split by item') }}</summary>
                        <div class="mt-2 grid max-h-40 gap-1 overflow-y-auto">
                            @php($paidLines = $this->paidLines())
                            @foreach ($payOrder->items as $item)
                                @php($isPaid = ($paidLines[$item->id] ?? 0) >= $item->quantity)
                                <label @class(['flex min-h-11 items-center justify-between gap-2 rounded-lg px-2', 'hover:bg-sunken' => ! $isPaid, 'opacity-60' => $isPaid])><span class="flex items-center gap-2"><input type="checkbox" wire:model.live="splitItems" value="{{ $item->id }}" @disabled($isPaid)>{{ $item->quantity }} × {{ $item->name }}</span>
                                    <span class="tabular-nums">@if ($isPaid)<span class="pill">{{ __('Paid') }}</span>@else{{ $money($item->total_minor) }}@endif</span></label>
                            @endforeach
                        </div></details>
                @endif
                <div class="grid grid-cols-3 gap-2" aria-label="{{ __('Keypad') }}">
                    @foreach (['7', '8', '9', '4', '5', '6', '1', '2', '3', '.', '0', '⌫'] as $d)
                        <button type="button" class="btn btn-quiet min-h-12 text-xl" x-on:click="key('{{ $d }}')" aria-label="{{ $d === '⌫' ? __('Delete') : $d }}">{{ $d }}</button>
                    @endforeach
                </div>
                @if ($payMethod === 'cash')
                    <p class="flex items-baseline justify-between"><span>{{ __('Change') }}</span>
                        <span class="text-3xl font-extrabold tabular-nums" x-text="(() => { const c = (parseFloat(amount || 0) * {{ 10 ** \App\Filament\Restaurant\Concerns\Money::decimals() }}) - {{ $due }}; return c > 0 ? window.posMoney(c) : '—'; })()"></span></p>
                @endif
                @error('amount')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                @error('payAmount')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                <div class="flex gap-2">
                    <button type="button" class="btn btn-quiet min-h-12 flex-1" x-on:click="modal = null">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-primary min-h-14 flex-[2] text-lg" wire:loading.attr="disabled">{{ __('Confirm payment') }}</button>
                </div>
            </form>
        @endif
    </div>

    {{-- Printed receipt (only visible when printing) --}}
    @if ($paidReference && ($receipt = \App\Models\Order::query()->with(['items', 'taxes', 'payments', 'branch'])->where('reference', $paidReference)->first()))
        <div class="pos-receipt hidden">
            <p><strong>{{ tenant()->name }}</strong></p>
            <p>{{ $receipt->branch?->name }} @if ($receipt->branch?->tax_number)· ABN {{ $receipt->branch->tax_number }}@endif</p>
            <p>{{ __('Tax invoice') }} · {{ $receipt->reference }} · {{ \App\Support\Branches\LocalTime::of($receipt->placed_at)?->format('d/m/Y H:i') }}</p>
            @foreach ($receipt->items as $item)<p>{{ $item->quantity }} × {{ $item->name }} — {{ $money($item->total_minor) }}</p>@endforeach
            @foreach ($receipt->taxes as $tax)<p>{{ $tax->name }} {{ $tax->is_inclusive ? __('included') : '' }}: {{ $money($tax->amount_minor) }}</p>@endforeach
            <p><strong>{{ __('Total') }}: {{ $money($receipt->total_minor) }}</strong></p>
            @if ($receipt->branch?->receipt_footer)<p>{{ $receipt->branch->receipt_footer }}</p>@endif
        </div>
    @endif

    @livewire(\Filament\Livewire\DatabaseNotifications::class)

    @php($moneyStyle = \App\Support\Money\MoneyFormat::for(tenant())->forBrowser())
    <script>
        // The till's money rule in the browser, the same as CurrencyStyle on the server.
        window.posMoney = (minor) => {
            const s = @js($moneyStyle['style'] ?? ['symbol' => tenant()->currency_code, 'position' => 'before', 'decimals' => 2, 'thousands' => ',']);
            const v = (Math.abs(minor) / 10 ** @js($moneyStyle['exponent'])).toFixed(s.decimals);
            let [whole, cents] = v.split('.');
            whole = whole.replace(/\B(?=(\d{3})+(?!\d))/g, s.thousands);
            const n = cents ? whole + (s.thousands === '.' ? ',' : '.') + cents : whole;
            const text = s.position === 'after' ? n + ' ' + s.symbol : s.symbol + (/\p{L}$/u.test(s.symbol) ? ' ' : '') + n;
            return (minor < 0 ? '-' : '') + text;
        };
    </script>

    <style>
        [x-cloak] { display: none !important; }
        @media print {
            body * { visibility: hidden; }
            .pos-receipt, .pos-receipt * { visibility: visible; }
            .pos-receipt { display: block !important; position: absolute; inset: 0; padding: 1rem; font: 12px/1.5 ui-monospace, monospace; color: black; }
        }
    </style>
</div>
