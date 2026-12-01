@php($format = \App\Support\Money\MoneyFormat::for(tenant()))
<div class="grid gap-8">
    <header>
        <h1 class="text-4xl font-extrabold">{{ tenant()->name }}</h1>
        <p class="mt-2 text-lg text-ink-soft">{{ $diningTable ? __('Ordering for table :name. Pay at the counter or when we bring the bill.', ['name' => $diningTable->name]) : __('Order for pickup.') }}</p>
    </header>

    <div class="grid gap-3">
        <label class="relative block max-w-md"><span class="sr-only">{{ __('Search the menu') }}</span>
            <x-ui.icon name="search" class="pointer-events-none absolute start-3 top-1/2 size-5 -translate-y-1/2 text-ink-soft" />
            <input type="search" wire:model.live.debounce.300ms="q" placeholder="{{ __('Search the menu') }}" class="input ps-10"></label>
        <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('Categories') }}">
            <button type="button" wire:click="$set('cat', null)" @class(['btn min-h-10', 'btn-primary' => $cat === null, 'btn-quiet' => $cat !== null]) aria-pressed="{{ $cat === null ? 'true' : 'false' }}">{{ __('All') }}</button>
            @foreach ($categories as $category)
                <button type="button" wire:click="$set('cat', {{ $category->id }})" @class(['btn min-h-10', 'btn-primary' => $cat === $category->id, 'btn-quiet' => $cat !== $category->id]) aria-pressed="{{ $cat === $category->id ? 'true' : 'false' }}">{{ $category->name }}</button>
            @endforeach
        </div>
    </div>

    @if ($order = $this->placedOrder())
        <x-ui.alert tone="primary" :title="__('Thank you! Your order number is :n', ['n' => $order->daily_number])">
            {{ __('The kitchen has it. Total :total.', ['total' => $format->format($order->total_minor)]) }}
        </x-ui.alert>
    @endif

    <div class="grid gap-8 lg:grid-cols-[1fr_22rem]">
        <div class="grid content-start gap-8">
            @forelse ($categories as $category)
                @if ($items->has($category->id))
                    <section aria-labelledby="cat-{{ $category->id }}">
                        <h2 id="cat-{{ $category->id }}" class="text-2xl font-bold">{{ $category->name }}</h2>
                        <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                            @foreach ($items[$category->id] as $item)
                                @php($soldOut = $item->sold_out_until?->isFuture())
                                <li class="panel flex items-start justify-between gap-4 p-4">
                                    <div class="min-w-0">
                                        <p class="font-bold">{{ $item->name }}</p>
                                        @if ($item->description)<p class="text-ink-soft">{{ $item->description }}</p>@endif
                                        <p class="mt-1"><x-money :minor="$item->price_minor" :format="$format" class="font-bold" /></p>
                                    </div>
                                    @if ($soldOut)
                                        <span class="pill shrink-0">{{ __('Sold out') }}</span>
                                    @else
                                        <button type="button" class="btn btn-primary shrink-0" wire:click="add({{ $item->id }})" aria-label="{{ __('Add :item', ['item' => $item->name]) }}">{{ __('Add') }}</button>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @empty
                <p class="text-ink-soft">{{ __('Nothing is being served right now. Please ask a member of staff.') }}</p>
            @endforelse
        </div>

        <aside class="grid content-start gap-4" aria-label="{{ __('Your order') }}">
            @if ($editing = $this->editing())
                <form wire:submit="confirmItem" class="panel grid gap-3 p-4">
                    <h2 class="text-lg font-bold">{{ $editing->name }}</h2>
                    @if ($editing->variations->where('is_active', true)->isNotEmpty())
                        <fieldset><legend class="font-medium">{{ __('Size') }}</legend>
                            @foreach ($editing->variations->where('is_active', true) as $variation)
                                <label class="flex items-center gap-2"><input type="radio" wire:model="editingVariation" value="{{ $variation->id }}"> {{ $variation->name }} · {{ $format->format($variation->price_minor) }}</label>
                            @endforeach
                        </fieldset>
                    @endif
                    @foreach ($editing->addonGroups as $group)
                        <fieldset><legend class="font-medium">{{ $group->name }} <span class="text-ink-soft">{{ $group->min_select > 0 ? __('required') : __('optional') }}</span></legend>
                            @foreach ($group->addons->where('is_active', true) as $addon)
                                <label class="flex items-center gap-2"><input type="checkbox" wire:model="editingAddons.{{ $addon->id }}"> {{ $addon->name }} @if ($addon->price_minor) · +{{ $format->format($addon->price_minor) }}@endif</label>
                            @endforeach
                        </fieldset>
                    @endforeach
                    @error('editingAddons')<p role="alert">{{ $message }}</p>@enderror
                    <div class="flex gap-2"><button type="submit" class="btn btn-primary">{{ __('Add to order') }}</button><button type="button" class="btn btn-secondary" wire:click="$set('editingItem', null)">{{ __('Cancel') }}</button></div>
                </form>
            @endif

            <form wire:submit="place" class="panel grid gap-3 p-4">
                <h2 class="text-lg font-bold">{{ __('Your order') }}</h2>
                <ul class="grid gap-2">
                    @forelse ($cart as $i => $line)
                        <li class="flex items-center justify-between gap-2">
                            <span>{{ $line['quantity'] }} × {{ $line['name'] }}</span>
                            <span class="flex items-center gap-2"><x-money :minor="$line['unit'] * $line['quantity']" :format="$format" />
                                <button type="button" class="btn btn-secondary" wire:click="remove({{ $i }})" aria-label="{{ __('Remove :item', ['item' => $line['name']]) }}">×</button></span>
                        </li>
                    @empty
                        <li class="text-ink-soft">{{ __('Nothing yet.') }}</li>
                    @endforelse
                </ul>
                <p class="flex justify-between font-bold"><span>{{ __('Total') }}</span><x-money :minor="$this->total()" :format="$format" /></p>
                <label class="grid gap-1"><span class="font-medium">{{ __('Your name') }}</span><input type="text" wire:model="name" class="input" maxlength="80" autocomplete="name"></label>
                @error('name')<p role="alert">{{ $message }}</p>@enderror
                @unless ($diningTable)
                    <label class="grid gap-1"><span class="font-medium">{{ __('Phone') }}</span><input type="tel" wire:model="phone" class="input" maxlength="32" autocomplete="tel"></label>
                @endunless
                @if (tenant() && app(\App\Support\Modules\TenantModules::class)->enabled(tenant(), 'growth'))
                    <label class="grid gap-1"><span class="font-medium">{{ __('Voucher or gift code') }}</span><input type="text" wire:model="code" class="input" maxlength="40"></label>
                @endif
                <label class="grid gap-1"><span class="font-medium">{{ __('Notes for the kitchen') }}</span><textarea wire:model="notes" class="input" rows="2" maxlength="200"></textarea></label>
                @error('code')<p role="alert">{{ $message }}</p>@enderror
                @error('lines')<p role="alert">{{ $message }}</p>@enderror
                @error('cart')<p role="alert">{{ $message }}</p>@enderror
                <button type="submit" class="btn btn-primary" @disabled($cart === [])>{{ __('Place order') }}</button>
            </form>
        </aside>
    </div>
</div>
