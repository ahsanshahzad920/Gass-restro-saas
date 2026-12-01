@php($money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m))
@php($operator = $this->operator())
@php($session = $this->posSession())
<x-filament-panels::page>
    <div class="flex flex-wrap items-center gap-3">
        <label class="flex items-center gap-2"><span class="font-medium">{{ __('Register') }}</span>
            <select wire:model.live="registerId" class="input">
                @foreach ($this->registerOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        </label>
        @if ($operator)
            <span class="pill">{{ __('Serving: :name', ['name' => $operator->name]) }}</span>
            <button type="button" class="btn btn-secondary" wire:click="signOut">{{ __('Switch staff') }}</button>
        @endif
    </div>

    @if ($this->register() === null)
        <x-ui.alert tone="accent">{{ __('Add a register under Operations → Registers to start selling.') }}</x-ui.alert>
    @elseif ($operator === null)
        {{-- Tap your tile, then your PIN. PINs may be shared, so the screen never says whose PIN it is. --}}
        <section class="panel p-6" aria-labelledby="who">
            <h2 id="who" class="text-xl font-bold">{{ __('Who is serving?') }}</h2>
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                @forelse ($this->staff() as $person)
                    <button type="button" wire:click="pickStaff({{ $person->id }})" @class(['btn', 'btn-primary' => $pinUserId === $person->id, 'btn-secondary' => $pinUserId !== $person->id]) aria-pressed="{{ $pinUserId === $person->id ? 'true' : 'false' }}">{{ $person->name }}</button>
                @empty
                    <p class="text-ink-soft">{{ __('Nobody has a POS PIN yet. Set one under Administration → Staff.') }}</p>
                @endforelse
            </div>
            @if ($pinUserId)
                <form wire:submit="signIn" class="mt-4 flex flex-wrap items-end gap-3">
                    <label class="grid gap-1"><span class="font-medium">{{ __('PIN') }}</span>
                        <input type="password" inputmode="numeric" autocomplete="off" maxlength="6" wire:model="pin" class="input" autofocus>
                    </label>
                    <button type="submit" class="btn btn-primary">{{ __('Sign in') }}</button>
                </form>
                @error('pin')<p class="mt-2 text-danger-ink" role="alert">{{ $message }}</p>@enderror
            @endif
        </section>
    @elseif ($session === null)
        <section class="panel p-6" aria-labelledby="open-reg">
            <h2 id="open-reg" class="text-xl font-bold">{{ __('This register is closed') }}</h2>
            <form wire:submit="openRegister" class="mt-4 flex flex-wrap items-end gap-3">
                <label class="grid gap-1"><span class="font-medium">{{ __('Opening float') }}</span><input type="number" step="0.01" min="0" wire:model="float" class="input"></label>
                <button type="submit" class="btn btn-primary">{{ __('Open register') }}</button>
            </form>
        </section>
    @else
        <div class="grid gap-6 xl:grid-cols-[1fr_24rem]">
            <section aria-label="{{ __('Menu') }}" class="grid content-start gap-4">
                <div class="flex flex-wrap gap-2" role="tablist">
                    <button type="button" role="tab" aria-selected="{{ $categoryId === null ? 'true' : 'false' }}" wire:click="$set('categoryId', null)" @class(['btn', 'btn-primary' => $categoryId === null, 'btn-secondary' => $categoryId !== null])>{{ __('All') }}</button>
                    @foreach ($this->categories() as $category)
                        <button type="button" role="tab" aria-selected="{{ $categoryId === $category->id ? 'true' : 'false' }}" wire:click="$set('categoryId', {{ $category->id }})" @class(['btn', 'btn-primary' => $categoryId === $category->id, 'btn-secondary' => $categoryId !== $category->id])>{{ $category->name }}</button>
                    @endforeach
                </div>
                <label class="grid max-w-sm gap-1"><span class="sr-only">{{ __('Search') }}</span>
                    <input type="search" wire:model.live.debounce.300ms="search" class="input" placeholder="{{ __('Search the menu') }}">
                </label>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($this->products() as $product)
                        @php($soldOut = $product->sold_out_until?->isFuture())
                        <button type="button" wire:click="add({{ $product->id }})" @disabled($soldOut) class="panel grid min-h-24 content-between gap-2 p-3 text-start disabled:opacity-50">
                            <span class="font-bold">{{ $product->name }}</span>
                            <span class="flex items-center justify-between gap-2">
                                <span class="tabular-nums">{{ $money($product->price_minor) }}</span>
                                @if ($soldOut)<span class="pill">{{ __('Sold out') }}</span>@endif
                            </span>
                        </button>
                    @endforeach
                </div>
            </section>

            <aside class="grid content-start gap-4" aria-label="{{ __('Order') }}">
                @if ($editing = $this->editing())
                    <form wire:submit="confirmItem" class="panel grid gap-3 p-4">
                        <h2 class="text-lg font-bold">{{ $editing->name }}</h2>
                        @if ($editing->variations->where('is_active', true)->isNotEmpty())
                            <fieldset><legend class="font-medium">{{ __('Size') }}</legend>
                                @foreach ($editing->variations->where('is_active', true) as $variation)
                                    <label class="flex items-center gap-2"><input type="radio" wire:model="editingVariation" value="{{ $variation->id }}"> {{ $variation->name }} · {{ $money($variation->price_minor) }}</label>
                                @endforeach
                            </fieldset>
                        @endif
                        @foreach ($editing->addonGroups as $group)
                            <fieldset><legend class="font-medium">{{ $group->name }} <span class="text-ink-soft">{{ $group->min_select > 0 ? __('required') : __('optional') }}</span></legend>
                                @foreach ($group->addons->where('is_active', true) as $addon)
                                    <label class="flex items-center gap-2"><input type="checkbox" wire:model="editingAddons.{{ $addon->id }}"> {{ $addon->name }} @if ($addon->price_minor) · +{{ $money($addon->price_minor) }}@endif</label>
                                @endforeach
                            </fieldset>
                        @endforeach
                        @error('editingAddons')<p class="text-danger-ink" role="alert">{{ $message }}</p>@enderror
                        <div class="flex gap-2"><button type="submit" class="btn btn-primary">{{ __('Add') }}</button><button type="button" class="btn btn-secondary" wire:click="$set('editingItem', null)">{{ __('Cancel') }}</button></div>
                    </form>
                @endif

                <section class="panel grid gap-3 p-4" aria-labelledby="cart-title">
                    <h2 id="cart-title" class="text-lg font-bold">{{ __('New order') }}</h2>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="{{ __('Order type') }}">
                        @foreach (['dine_in' => __('Dine in'), 'pickup' => __('Takeaway'), 'delivery' => __('Delivery')] as $value => $label)
                            <label @class(['btn', 'btn-primary' => $orderType === $value, 'btn-secondary' => $orderType !== $value])><input type="radio" class="sr-only" wire:model.live="orderType" value="{{ $value }}">{{ $label }}</label>
                        @endforeach
                    </div>
                    @if ($orderType === 'dine_in')
                        <label class="grid gap-1"><span class="font-medium">{{ __('Table') }}</span>
                            <select wire:model="tableId" class="input"><option value="">{{ __('Choose…') }}</option>
                                @foreach ($this->tables() as $table)<option value="{{ $table->id }}">{{ $table->name }} · {{ __(ucfirst(str_replace('_', ' ', $table->status->value))) }}</option>@endforeach
                            </select>
                        </label>
                        @error('tableId')<p class="text-danger-ink" role="alert">{{ $message }}</p>@enderror
                    @endif
                    <label class="grid gap-1"><span class="font-medium">{{ __('Customer name') }}</span><input type="text" wire:model="customerName" class="input" maxlength="80"></label>
                    @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('growth'))
                        <div class="grid gap-2">
                            @if ($picked = $this->customer())
                                <p class="flex items-center justify-between gap-2"><span>{{ $picked->name }} · {{ trans_choice(':count point|:count points', (int) $picked->points_balance, ['count' => (int) $picked->points_balance]) }}</span>
                                    <button type="button" class="btn btn-secondary" wire:click="$set('customerId', null)">{{ __('Change') }}</button></p>
                                @if ($this->rewards() !== [])
                                    <label class="grid gap-1"><span class="font-medium">{{ __('Use a reward') }}</span>
                                        <select wire:model.live="rewardId" class="input"><option value="">{{ __('None') }}</option>@foreach ($this->rewards() as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</select>
                                    </label>
                                @endif
                            @else
                                <label class="grid gap-1"><span class="font-medium">{{ __('Customer (name or phone)') }}</span><input type="search" wire:model.live.debounce.300ms="customerSearch" class="input" maxlength="120"></label>
                                @foreach ($this->customerMatches() as $match)
                                    <button type="button" class="btn btn-secondary justify-start" wire:click="pickCustomer({{ $match->id }})">{{ $match->name }} @if ($match->phone)· {{ $match->phone }}@endif</button>
                                @endforeach
                                @if (mb_strlen(trim($customerSearch)) >= 2)
                                    <div class="flex gap-2"><input type="tel" wire:model="newPhone" class="input" placeholder="{{ __('Phone') }}" aria-label="{{ __('Phone for the new customer') }}"><button type="button" class="btn btn-secondary" wire:click="addCustomer">{{ __('Add customer') }}</button></div>
                                @endif
                            @endif
                            @if ($this->manualDiscounts() !== [])
                                <label class="grid gap-1"><span class="font-medium">{{ __('Discount') }}</span>
                                    <select wire:model.live="manualDiscountId" class="input"><option value="">{{ __('None') }}</option>@foreach ($this->manualDiscounts() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                                </label>
                            @endif
                            <label class="grid gap-1"><span class="font-medium">{{ __('Voucher code') }}</span><input type="text" wire:model.live.debounce.500ms="code" class="input" maxlength="40"></label>
                            @error('code')<p role="alert">{{ $message }}</p>@enderror
                            @error('rewardId')<p role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endif

                    <ul class="grid gap-2">
                        @forelse ($cart as $i => $line)
                            <li class="flex items-center justify-between gap-2 border-b border-line pb-2">
                                <span class="min-w-0">{{ $line['name'] }}</span>
                                <span class="flex items-center gap-1">
                                    <button type="button" class="btn btn-secondary" wire:click="quantity({{ $i }}, -1)" aria-label="{{ __('One less :item', ['item' => $line['name']]) }}">−</button>
                                    <span class="w-6 text-center tabular-nums">{{ $line['quantity'] }}</span>
                                    <button type="button" class="btn btn-secondary" wire:click="quantity({{ $i }}, 1)" aria-label="{{ __('One more :item', ['item' => $line['name']]) }}">+</button>
                                    <span class="w-20 text-end tabular-nums">{{ $money($line['unit'] * $line['quantity']) }}</span>
                                </span>
                            </li>
                        @empty
                            <li class="text-ink-soft">{{ __('Tap dishes to add them.') }}</li>
                        @endforelse
                    </ul>
                    @if ($cart !== [] && ($off = $this->preview()) > 0)<p class="flex justify-between"><span>{{ __('Discounts') }}</span><span class="tabular-nums">−{{ $money($off) }}</span></p>@endif
                    <p class="flex justify-between text-lg font-bold"><span>{{ __('Estimate') }}</span><span class="tabular-nums">{{ $money($this->cartTotal()) }}</span></p>
                    @error('lines')<p class="text-danger-ink" role="alert">{{ $message }}</p>@enderror
                    <button type="button" class="btn btn-primary" wire:click="send" @disabled($cart === [])>{{ __('Send to kitchen') }}</button>
                </section>

                <section class="panel grid gap-3 p-4" aria-labelledby="pay-title">
                    <h2 id="pay-title" class="text-lg font-bold">{{ __('Take payment') }}</h2>
                    <label class="grid gap-1"><span class="font-medium">{{ __('Order') }}</span>
                        <select wire:change="selectOrder($event.target.value)" class="input"><option value="">{{ __('Choose…') }}</option>
                            @foreach ($this->openOrders() as $open)<option value="{{ $open->id }}" @selected($orderId === $open->id)>#{{ $open->daily_number }} · {{ $open->table_name ?? $open->customer_name }} · {{ $money($open->total_minor) }}</option>@endforeach
                        </select>
                    </label>
                    @if ($order = $this->order())
                        <p>{{ __('Total') }}: <strong class="tabular-nums">{{ $money($order->total_minor) }}</strong></p>
                        <div class="flex gap-2" role="radiogroup" aria-label="{{ __('Method') }}">
                            @foreach (array_filter(['card' => __('Card'), 'cash' => __('Cash'), 'gift_card' => \App\Filament\Restaurant\RestaurantResource::moduleOn('growth') ? __('Gift card') : null]) as $value => $label)
                                <label @class(['btn', 'btn-primary' => $payMethod === $value, 'btn-secondary' => $payMethod !== $value])><input type="radio" class="sr-only" wire:model.live="payMethod" value="{{ $value }}">{{ $label }}</label>
                            @endforeach
                        </div>
                        @if ($payMethod === 'gift_card')<label class="grid gap-1"><span class="font-medium">{{ __('Gift card code') }}</span><input type="text" wire:model="giftCode" class="input" maxlength="24"></label>@error('code')<p role="alert">{{ $message }}</p>@enderror @endif
                        <label class="grid gap-1"><span class="font-medium">{{ $payMethod === 'cash' ? __('Cash given') : __('Amount') }}</span><input type="number" step="0.01" min="0" wire:model="payAmount" class="input"></label>
                        <p class="text-ink-soft">{{ __('Enter less than the total to split the bill.') }}</p>
                        @error('amount')<p class="text-danger-ink" role="alert">{{ $message }}</p>@enderror
                        <button type="button" class="btn btn-primary" wire:click="pay">{{ __('Pay') }}</button>
                    @endif
                </section>
            </aside>
        </div>
    @endif
</x-filament-panels::page>
