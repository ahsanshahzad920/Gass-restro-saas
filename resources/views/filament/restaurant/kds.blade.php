@php($counts = $this->counts())
@php($delay = $this->delay())
<x-filament-panels::page>
    <div wire:poll.5s="refreshTickets" class="flex flex-wrap items-center gap-3">
        <label class="flex items-center gap-2"><span class="font-medium">{{ __('Branch') }}</span>
            <select wire:model.live="branch" class="input">@foreach ($this->branchOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
        </label>
        <label class="flex items-center gap-2"><span class="font-medium">{{ __('Station') }}</span>
            <select wire:model.live="station" class="input"><option value="">{{ __('All stations') }}</option>@foreach ($this->stations() as $s)<option value="{{ $s }}">{{ ucfirst($s) }}</option>@endforeach</select>
        </label>
        <p class="ms-auto text-ink-soft" aria-live="polite">{{ __('Updated :time · Live', ['time' => \App\Support\Branches\LocalTime::now()->format('H:i:s')]) }}</p>
    </div>

    <div class="flex flex-wrap gap-2" role="tablist" aria-label="{{ __('Tickets') }}">
        @foreach (['active' => __('Active'), 'new' => __('New').' '.$counts['new'], 'preparing' => __('Preparing').' '.$counts['preparing'], 'ready' => __('Ready').' '.$counts['ready'], 'completed' => __('Completed')] as $key => $label)
            <button type="button" role="tab" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" wire:click="$set('tab', '{{ $key }}')" @class(['btn', 'btn-primary' => $tab === $key, 'btn-secondary' => $tab !== $key])>{{ $label }}</button>
        @endforeach
        @if ($counts['late'] > 0)<span class="pill self-center" role="status">{{ trans_choice(':count late|:count late', $counts['late'], ['count' => $counts['late']]) }}</span>@endif
    </div>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @forelse ($this->orders() as $order)
            @php($minutes = (int) $order->placed_at->diffInMinutes(now()))
            @php($late = $minutes >= $delay && ! in_array($order->status->value, ['ready', 'completed'], true))
            @foreach ($order->items->groupBy('batch') as $batch => $roundItems)
            @php($order->setRelation('items', $roundItems))
            <article @class(['panel grid content-start gap-3 p-4', 'ring-2 ring-danger' => $late]) aria-labelledby="ticket-{{ $order->id }}-{{ $batch }}">
                <header class="flex items-start justify-between gap-2">
                    <div>
                        <h2 id="ticket-{{ $order->id }}-{{ $batch }}" class="text-2xl font-extrabold">#{{ str_pad((string) $order->daily_number, 2, '0', STR_PAD_LEFT) }}@if ($batch > 1) <span class="text-base font-semibold text-accent-ink">· {{ __('Round :n', ['n' => $batch]) }}</span>@endif</h2>
                        <p class="text-ink-soft">{{ __(ucfirst(str_replace('_', ' ', $order->type->value))) }} · {{ $order->table_name ? __('Table :name', ['name' => $order->table_name]) : $order->customer_name }}@if ($order->delivery_status) · {{ __('Uber: :s', ['s' => __(ucfirst(str_replace('_', ' ', $order->delivery_status)))]) }}@endif</p>
                    </div>
                    <p @class(['pill', 'font-bold' => $late])><time datetime="{{ $order->placed_at->toIso8601String() }}">{{ trans_choice(':count min|:count min', $minutes, ['count' => $minutes]) }}</time>@if ($late) · {{ __('Late') }}@endif</p>
                </header>
                <p class="text-ink-soft">{{ __(':ready of :total ready', ['ready' => $order->items->where('kitchen_status', 'ready')->count(), 'total' => $order->items->count()]) }}</p>
                <ul class="grid gap-2">
                    @foreach ($order->items as $item)
                        <li class="flex items-start justify-between gap-2 border-b border-line pb-2">
                            <div class="min-w-0">
                                <p @class(['font-bold', 'line-through opacity-60' => $item->kitchen_status === 'ready'])>{{ $item->quantity }} × {{ $item->name }}</p>
                                @foreach ($item->addons as $addon)<p class="text-ink-soft">+ {{ $addon->name }}</p>@endforeach
                                @if ($item->notes)<p class="text-ink-soft">“{{ $item->notes }}”</p>@endif
                            </div>
                            @can('kds.bump')
                                @if ($item->kitchen_status === 'new')
                                    <button type="button" class="btn btn-secondary" wire:click="itemStatus({{ $item->id }}, 'preparing')">{{ __('Start') }}</button>
                                @elseif ($item->kitchen_status === 'preparing')
                                    <button type="button" class="btn btn-primary" wire:click="itemStatus({{ $item->id }}, 'ready')">{{ __('Ready') }}</button>
                                @else
                                    <button type="button" class="btn btn-secondary" wire:click="itemStatus({{ $item->id }}, 'preparing')" aria-label="{{ __('Undo ready for :item', ['item' => $item->name]) }}">{{ __('Undo') }}</button>
                                @endif
                            @endcan
                        </li>
                    @endforeach
                </ul>
                @can('kds.bump')
                    @if ($order->status->value !== 'completed')
                        <button type="button" class="btn btn-primary" wire:click="bump({{ $order->id }})">{{ $order->status->value === 'ready' ? __('Served, clear ticket') : __('All ready') }}</button>
                    @endif
                @endcan
            </article>
            @endforeach
        @empty
            <p class="text-ink-soft">{{ __('No tickets. New orders appear here by themselves.') }}</p>
        @endforelse
    </div>

    <script>
        window.addEventListener('order-new', () => document.dispatchEvent(new CustomEvent('order:new')));
    </script>
</x-filament-panels::page>
