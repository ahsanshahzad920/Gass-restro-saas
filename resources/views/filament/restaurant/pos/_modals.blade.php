{{-- Shared POS modals + receipt + money helper. Included by pos.blade.php and pos-new.blade.php. --}}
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
                <label class="grid gap-1"><span class="font-medium">{{ __('Note (optional)') }}</span>
                    <input type="text" wire:model="editingNote" class="input min-h-11" maxlength="120" placeholder="{{ __('e.g. no onions, extra spicy') }}"></label>
                <div class="flex items-center justify-between" x-data="{ q: @entangle('editingQuantity').live }">
                    <span class="font-medium">{{ __('Quantity') }}</span>
                    <div class="flex items-center gap-3">
                        <button type="button" class="btn btn-quiet size-11 text-xl" x-on:click="q = Math.max(1, (parseInt(q) || 1) - 1)" aria-label="{{ __('Fewer') }}">−</button>
                        <span class="w-8 text-center text-xl font-bold tabular-nums" x-text="q"></span>
                        <button type="button" class="btn btn-quiet size-11 text-xl" x-on:click="q = Math.min(99, (parseInt(q) || 1) + 1)" aria-label="{{ __('More') }}">+</button>
                    </div>
                </div>
                @error('editingAddons')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            </div>
            <footer class="flex gap-2 border-t border-line p-4">
                <button type="button" class="btn btn-quiet min-h-12 flex-1" wire:click="$set('editingItem', null)">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-primary min-h-12 flex-[2]">{{ __('Add') }} · {{ $money($this->editingPrice()) }}</button>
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
        @if ($this->newUi())
            <label class="grid gap-1"><span class="font-medium">{{ __('Hold label (optional)') }}</span><input type="text" wire:model="holdLabel" class="input min-h-11" maxlength="60" placeholder="{{ __('e.g. Birthday – Sam') }}"></label>
            @if ($this->order() !== null && ($events = $this->timeline()) !== [])
                <div class="rounded-xl bg-sunken p-3">
                    <h3 class="mb-1 font-semibold">{{ __('Timeline') }}</h3>
                    <ol class="grid gap-1 text-sm text-ink-soft">
                        @foreach ($events as $e)<li><span class="tabular-nums">{{ $e['at'] }}</span> · {{ $e['label'] }}@if ($e['note']) — {{ $e['note'] }}@endif</li>@endforeach
                    </ol>
                </div>
            @endif
        @endif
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
            @php($codeError = $this->codeError())
            @if ($codeError)<p class="text-danger" role="alert">{{ $codeError }}</p>
            @elseif ($this->codeApplied())<p class="text-success" role="status">{{ __('Code applied.') }}</p>@endif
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
                @php($paidOrder = \App\Models\Order::query()->where('reference', $paidReference)->first())
                <button type="button" class="btn btn-quiet min-h-12 flex-1" @if ($paidOrder) x-on:click="window.posPrint(@js(route('panel.orders.receipt', [tenant()->slug, $paidOrder->id])))" @endif><x-ui.icon name="printer" class="size-4" />{{ __('Print receipt') }}</button>
                <button type="button" class="btn btn-primary min-h-12 flex-1" wire:click="newOrder">{{ __('New order') }}</button>
            </div>
        </div>
    @elseif ($payOrder = $this->order())
        @php($due = $this->due($payOrder))
        <form wire:submit="pay" class="grid max-h-[92vh] w-full max-w-md gap-4 overflow-y-auto rounded-3xl bg-card p-5" x-on:click.outside="modal = null"
            x-data="{ amount: @entangle('payAmount').live, key(d) { this.amount = d === 'C' ? '' : (d === '⌫' ? String(this.amount ?? '').slice(0, -1) : String(this.amount ?? '') + d) } }"
            x-init="$wire.set('payKey', (crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random()))">
            <div class="flex items-baseline justify-between">
                <h2 id="pay-title" class="text-xl font-bold">{{ __('Order #:n', ['n' => $payOrder->daily_number]) }}</h2>
                <p class="text-right"><span class="block text-sm text-ink-soft">{{ __('Due') }}</span><span class="text-3xl font-extrabold text-primary-ink tabular-nums">{{ $money($due) }}</span></p>
            </div>
            {{-- Real buttons (not sr-only radios): one tap always switches the method. --}}
            <div class="grid grid-cols-3 gap-2" role="radiogroup" aria-label="{{ __('Method') }}">
                @foreach (array_filter(['cash' => __('Cash'), 'card' => __('Card'), 'gift_card' => $growth ? __('Gift card') : null]) as $value => $label)
                    <button type="button" role="radio" aria-checked="{{ $payMethod === $value ? 'true' : 'false' }}" wire:click="$set('payMethod', '{{ $value }}')" @class([$tile, $on => $payMethod === $value, $off => $payMethod !== $value])>{{ $label }}</button>
                @endforeach
            </div>
            @if ($payMethod === 'gift_card')
                <label class="grid gap-1"><span class="font-medium">{{ __('Gift card code') }}</span><input type="text" wire:model="giftCode" class="input min-h-11 uppercase" maxlength="24"></label>
                @error('code')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            @endif
            @if ($payMethod === 'card')
                <label class="grid gap-1"><span class="font-medium">{{ __('Card reference (optional)') }}</span>
                    <input type="text" wire:model="cardReference" class="input min-h-11" maxlength="40" placeholder="{{ __('Last 4 digits or terminal ref') }}"></label>
            @endif
            @if ($payMethod === 'cash')
                <div class="flex flex-wrap gap-2">
                    @foreach ($this->quickAmounts($due) as $i => $quick)
                        <button type="button" class="btn btn-quiet min-h-11" x-on:click="amount = '{{ number_format($quick / (10 ** \App\Filament\Restaurant\Concerns\Money::decimals()), \App\Filament\Restaurant\Concerns\Money::decimals(), '.', '') }}'">{{ $i === 0 ? __('Exact') : $money($quick) }}</button>
                    @endforeach
                </div>
            @endif
            @if ($this->newUi())
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm text-ink-soft">{{ __('Tip') }}@if ($payOrder->tip_minor > 0)<span class="ms-1 font-semibold text-ink">{{ $money($payOrder->tip_minor) }}</span>@endif</span>
                    @foreach ([10, 15, 20] as $pct)
                        <button type="button" class="btn btn-quiet btn-small min-h-11" wire:click="addTip({{ (int) round($payOrder->subtotal_minor * $pct / 100) }})">{{ $pct }}%</button>
                    @endforeach
                    <button type="button" class="btn btn-quiet btn-small min-h-11" wire:click="addTip(0)">{{ __('No tip') }}</button>
                </div>
            @endif
            <label class="grid gap-1"><span class="font-medium">{{ $payMethod === 'cash' ? __('Cash given') : __('Amount') }}</span>
                {{-- Enter acts as Confirm, but only when the amount is valid (> 0); otherwise it never submits. --}}
                <input type="text" inputmode="decimal" x-model="amount" x-on:keydown.enter="if (! (parseFloat(amount) > 0)) $event.preventDefault()" class="input min-h-12 text-2xl font-bold tabular-nums"></label>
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
            {{-- Sticky footer so Confirm is always reachable even when the body scrolls (1280×720). --}}
            <div class="sticky bottom-0 -mx-5 -mb-5 flex gap-2 border-t border-line bg-card px-5 pb-5 pt-3">
                <button type="button" class="btn btn-quiet min-h-12 flex-1" x-on:click="modal = null">{{ __('Cancel') }}</button>
                @if ($due <= 0)
                    <button type="button" class="btn btn-primary min-h-14 flex-[2] text-lg" disabled>{{ __('Already paid') }}</button>
                @else
                    {{-- Disabled with a spinner while the pay action runs, so a double-click / double-Enter can't fire twice. --}}
                    <button type="submit" class="btn btn-primary min-h-14 flex-[2] text-lg" wire:loading.attr="disabled" wire:target="pay">
                        <span wire:loading.remove wire:target="pay">{{ __('Confirm payment') }}</span>
                        <span wire:loading wire:target="pay" class="inline-flex items-center gap-2"><x-ui.icon name="loader-circle" class="size-5 animate-spin" />{{ __('Processing…') }}</span>
                    </button>
                @endif
            </div>
        </form>
    @endif
</div>

{{-- Refund --}}
@if ($this->newUi() && ($refundOrder = $this->order()) !== null)
    <div x-show="modal === 'refund'" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-ink/40 p-4" role="dialog" aria-modal="true" aria-labelledby="refund-title">
        @php($refundablePayments = $this->refundablePayments($refundOrder))
        <form wire:submit="refundOrder" class="grid max-h-[92vh] w-full max-w-md gap-3 overflow-y-auto rounded-3xl bg-card p-5" x-on:click.outside="modal = null"
            x-data="{ amount: @entangle('refundAmount').live, lines: {}, sum() { this.amount = (Object.values(this.lines).reduce((a, b) => a + b, 0) / {{ 10 ** \App\Filament\Restaurant\Concerns\Money::decimals() }}).toFixed({{ \App\Filament\Restaurant\Concerns\Money::decimals() }}) } }">
            <h2 id="refund-title" class="text-xl font-bold">{{ __('Refund order #:n', ['n' => $refundOrder->daily_number]) }}</h2>
            <p class="flex justify-between text-sm"><span>{{ __('Paid') }}</span><span class="tabular-nums">{{ $money(app(\App\Actions\Orders\TakePayment::class)->paid($refundOrder)) }}</span></p>
            @if ($refundOrder->refunded_minor > 0)<p class="flex justify-between text-sm text-danger"><span>{{ __('Already refunded') }}</span><span class="tabular-nums">−{{ $money($refundOrder->refunded_minor) }}</span></p>@endif

            @if ($refundablePayments->count() > 1)
                <label class="grid gap-1"><span class="font-medium">{{ __('Refund to') }}</span>
                    <select wire:model.live="refundPaymentId" class="input min-h-11">
                        @foreach ($refundablePayments as $rp)<option value="{{ $rp->id }}">{{ ucfirst($rp->method) }} · {{ $money($rp->amount_minor) }}</option>@endforeach
                    </select></label>
            @endif

            @if ($refundOrder->items->count() > 0)
                <details class="rounded-xl border border-line p-2"><summary class="cursor-pointer font-medium">{{ __('Refund whole items') }}</summary>
                    <div class="mt-2 grid max-h-40 gap-1 overflow-y-auto">
                        @foreach ($refundOrder->items as $line)
                            <label class="flex min-h-11 items-center justify-between gap-2 rounded-lg px-2 hover:bg-sunken"><span class="flex items-center gap-2"><input type="checkbox" x-on:change="$event.target.checked ? lines[{{ $line->id }}] = {{ $line->total_minor }} : delete lines[{{ $line->id }}]; sum()">{{ $line->quantity }} × {{ $line->name }}</span><span class="tabular-nums">{{ $money($line->total_minor) }}</span></label>
                        @endforeach
                    </div></details>
            @endif

            <label class="grid gap-1"><span class="font-medium">{{ __('Amount to refund') }}</span><input type="text" inputmode="decimal" x-model="amount" class="input min-h-12 text-xl" required></label>
            <label class="grid gap-1"><span class="font-medium">{{ __('Reason') }}</span><input type="text" wire:model.live.debounce.400ms="refundReason" class="input min-h-11" maxlength="200" required></label>
            <label class="flex min-h-11 items-center gap-2"><input type="checkbox" wire:model="refundRestock">{{ __('Put the ingredients back into stock') }}</label>
            @error('refundAmount')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            @error('refundReason')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            <div class="flex gap-2"><button type="button" class="btn btn-quiet min-h-12 flex-1" x-on:click="modal = null">{{ __('Cancel') }}</button><button type="submit" class="btn btn-danger min-h-12 flex-1" wire:loading.attr="disabled">{{ __('Refund') }}</button></div>
        </form>
    </div>
@endif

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

{{-- Kept out of the Livewire morph: on a POS re-render (e.g. Switch staff) Livewire would re-clone
     Filament's notifications/modal Alpine markup into a scope where its x-data isn't registered,
     throwing "isWindowVisible is not defined" / "isOpen is not defined". wire:ignore skips it. --}}
{{-- We render our own bell in the top bar; hide this component's built-in trigger (the stray bell),
     keeping only its modal (opened via $dispatch('open-modal', {id:'database-notifications'})). --}}
<style>.pos-notif-host .fi-modal-trigger { display: none !important; }</style>
<div wire:ignore class="pos-notif-host">
    @livewire(\Filament\Livewire\DatabaseNotifications::class)
</div>

@php($moneyStyle = \App\Support\Money\MoneyFormat::for(tenant())->forBrowser())
<script>
    window.posMoney = (minor) => {
        const s = @js($moneyStyle['style'] ?? ['symbol' => tenant()->currency_code, 'position' => 'before', 'decimals' => 2, 'thousands' => ',']);
        const v = (Math.abs(minor) / 10 ** @js($moneyStyle['exponent'])).toFixed(s.decimals);
        let [whole, cents] = v.split('.');
        whole = whole.replace(/\B(?=(\d{3})+(?!\d))/g, s.thousands);
        const n = cents ? whole + (s.thousands === '.' ? ',' : '.') + cents : whole;
        const text = s.position === 'after' ? n + ' ' + s.symbol : s.symbol + (/\p{L}$/u.test(s.symbol) ? ' ' : '') + n;
        return (minor < 0 ? '-' : '') + text;
    };

    // Print a thermal view (receipt / kitchen ticket) through a hidden iframe pointed at its own minimal
    // route — never window.print() on the POS page itself (which would print the whole back office).
    window.posPrint = (url) => {
        let frame = document.getElementById('pos-print-frame');
        if (! frame) {
            frame = document.createElement('iframe');
            frame.id = 'pos-print-frame';
            frame.setAttribute('aria-hidden', 'true');
            frame.style.cssText = 'position:fixed;left:-9999px;top:0;width:0;height:0;border:0;';
            document.body.appendChild(frame);
        }
        frame.src = url; // the print view auto-prints itself on load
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
