{{-- New 3-panel POS (behind pos.new_ui), picked by Pos::getView(). Single root element so it
     stays the Livewire component root; reuses the Pos component methods and the shared partials. --}}
@php
    $money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m);
    $operator = $this->operator();
    $session = $this->posSession();
    $user = auth()->user();
    $growth = \App\Filament\Restaurant\RestaurantResource::moduleOn('growth');
    $home = \App\Filament\Restaurant\Pages\Hub::canAccess() ? \App\Filament\Restaurant\Pages\Hub::getUrl() : url('manage/'.tenant()->slug);
    $tile = 'grid min-h-11 place-items-center whitespace-nowrap rounded-xl border px-3 text-sm font-semibold transition';
    $on = 'border-primary bg-primary text-on-primary';
    $off = 'border-line bg-card text-ink hover:border-line-strong';
@endphp
<div
    class="pos flex h-dvh flex-col bg-paper text-ink"
    wire:poll.10s="pollIncoming"
    x-data="{
        tab: 'menu', modal: null, tableTab: @entangle('rightTab').live,
        audioReady: false, offline: ! navigator.onLine, actx: null,
        unlock() { if (this.audioReady) return; try { this.actx = new (window.AudioContext || window.webkitAudioContext)(); this.audioReady = true; } catch (e) {} },
        chime() { if (! this.audioReady || ! this.actx) return; try { const c = this.actx, o = c.createOscillator(), g = c.createGain(); o.connect(g); g.connect(c.destination); o.type = 'sine'; o.frequency.value = 880; g.gain.setValueAtTime(0.0001, c.currentTime); g.gain.exponentialRampToValueAtTime(0.25, c.currentTime + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, c.currentTime + 0.4); o.start(); o.stop(c.currentTime + 0.42); } catch (e) {} },
    }"
    x-on:pointerdown="unlock()"
    x-on:online.window="offline = false"
    x-on:offline.window="offline = true"
    x-on:pos-new-order.window="chime()"
    x-on:pos-show.window="tab = $event.detail.tab"
    x-on:open-pos-modal.window="modal = $event.detail.id"
    x-on:close-pos-modal.window="modal = null"
    x-on:keydown.window="
        const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes($event.target.tagName);
        if ($event.key === '/' && ! typing) { $event.preventDefault(); $refs.search?.focus(); }
        if ($event.key === 'F2') { $event.preventDefault(); $wire.startPayment(); }
        if ($event.key === 'F4') { $event.preventDefault(); $wire.send(); }
        if ($event.key === 'Escape') { modal = null; $wire.set('editingItem', null); $wire.set('noteLine', null); }
    "
    x-effect="document.body.style.overflow = (modal || $wire.editingItem) ? 'hidden' : ''"
>
    <style>
        .pos .no-scrollbar{scrollbar-width:none}
        .pos .no-scrollbar::-webkit-scrollbar{display:none}
    </style>
    <div x-show="offline" x-cloak class="bg-danger px-4 py-1.5 text-center text-sm font-semibold text-on-danger" role="alert">{{ __('Offline — changes will retry when the connection returns.') }}</div>
    <header class="flex flex-wrap items-center gap-3 border-b border-line bg-card px-4 py-2">
        <a href="{{ $home }}" class="flex min-h-11 items-center gap-2 font-bold" aria-label="{{ __('Back to the dashboard') }}">
            <x-brand.mark class="size-8" /><span class="hidden sm:inline">{{ tenant()->name }}</span>
        </a>
        @if ($this->menus()->count() > 1)
            <label class="flex items-center gap-2"><span class="sr-only">{{ __('Menu') }}</span>
                <select wire:model.live="menuId" class="input min-h-11"><option value="">{{ __('All menus') }}</option>@foreach ($this->menus() as $m)<option value="{{ $m->id }}">{{ $m->name }}</option>@endforeach</select>
            </label>
        @endif
        @if ($this->registerOptions() !== [])
            <label class="flex items-center gap-2"><span class="sr-only">{{ __('Register') }}</span>
                <select wire:model.live="registerId" class="input min-h-11">@foreach ($this->registerOptions() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            </label>
        @endif
        @if ($session)
            <span class="pill hidden lg:inline-flex">{{ __('Open · float :f', ['f' => $money($session->opening_float_minor)]) }}</span>
        @endif
        <div class="ms-auto flex items-center gap-2">
            @if ($operator)
                <span class="pill hidden md:inline-flex">{{ __('Serving: :name', ['name' => $operator->name]) }}</span>
                <button type="button" class="btn btn-quiet min-h-11" wire:click="signOut">{{ __('Switch staff') }}</button>
            @endif
            @if ($session)
                @can('register.close')<button type="button" class="btn btn-quiet min-h-11" x-on:click="modal = 'close'">{{ __('Close register') }}</button>@endcan
            @endif
            @php($incoming = $this->incomingCount())
            @if ($incoming > 0)
                <button type="button" class="btn btn-quiet relative min-h-11 gap-1" x-on:click="tableTab = 'orders'" aria-label="{{ trans_choice(':count new online order|:count new online orders', $incoming, ['count' => $incoming]) }}">
                    <x-ui.icon name="bell-ring" class="size-5 text-accent-ink" /><span class="rounded-full bg-accent-soft px-2 text-sm font-bold text-on-accent-soft">{{ $incoming }}</span>
                </button>
            @endif
            <button type="button" class="btn btn-quiet btn-icon relative min-h-11 min-w-11" x-on:click="$dispatch('open-modal', { id: 'database-notifications' })" aria-label="{{ __('Notifications') }}">
                <x-ui.icon name="bell" class="size-5" />
                @if (($unread = $this->unreadNotifications()) > 0)<span class="absolute -end-1 -top-1 grid size-5 place-items-center rounded-full bg-danger text-xs text-on-danger">{{ $unread }}</span>@endif
            </button>
            <button type="button" class="btn btn-quiet btn-icon min-h-11 min-w-11" aria-label="{{ __('Full screen') }}"
                x-on:click="document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen()">
                <x-ui.icon name="maximize" class="size-5" />
            </button>
            <div class="relative" x-data="{ accountOpen: false }">
                <button type="button" x-on:click="accountOpen = ! accountOpen" class="grid size-10 place-items-center rounded-full bg-primary-soft font-bold text-on-primary-soft" title="{{ $user?->name }}" aria-haspopup="menu" x-bind:aria-expanded="accountOpen ? 'true' : 'false'" aria-label="{{ __('Account') }}">{{ \Illuminate\Support\Str::of((string) $user?->name)->explode(' ')->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}</button>
                <div x-show="accountOpen" x-cloak x-transition x-on:click.outside="accountOpen = false" x-on:keydown.escape.window="accountOpen = false" class="absolute end-0 top-12 z-50 w-56 rounded-xl border border-line bg-card p-2 text-ink shadow-lg" role="menu">
                    <div class="px-3 py-2">
                        <p class="truncate font-semibold">{{ $user?->name }}</p>
                        <p class="truncate text-xs text-ink-soft">{{ $user?->email }}</p>
                    </div>
                    <form method="POST" action="{{ route('filament.restaurant.auth.logout') }}">@csrf
                        <button type="submit" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-start font-semibold hover:bg-primary-soft" role="menuitem">
                            <x-ui.icon name="log-out" class="size-4" />{{ __('Log out') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </header>

    @if ($this->register() === null)
        @can('register.open')
            <section class="m-auto w-full max-w-md p-6" aria-labelledby="new-reg">
                <h1 id="new-reg" class="text-2xl font-extrabold">{{ __('Add a register') }}</h1>
                <p class="mt-1 text-ink-soft">{{ __('Name the till for this branch to start selling.') }}</p>
                <form wire:submit="createRegister" class="mt-4 flex flex-wrap items-end gap-3">
                    <label class="grid gap-1"><span class="font-medium">{{ __('Register name') }}</span><input type="text" wire:model="registerName" class="input min-h-12" maxlength="60" placeholder="{{ __('Front counter') }}" autofocus></label>
                    <button type="submit" class="btn btn-primary min-h-12">{{ __('Create register') }}</button>
                </form>
                @error('registerName')<p class="mt-2 text-danger" role="alert">{{ $message }}</p>@enderror
            </section>
        @else
            <div class="m-6"><x-ui.alert tone="accent">{{ __('Ask a manager to add a register for this branch.') }}</x-ui.alert></div>
        @endcan
    @elseif ($operator === null)
        <section class="m-auto w-full max-w-2xl p-6" aria-labelledby="who">
            <h1 id="who" class="text-2xl font-extrabold">{{ __('Who is serving?') }}</h1>
            @php($clockedIn = $this->clockedInUserIds())
            <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
                @forelse ($this->staff() as $person)
                    <button type="button" wire:click="pickStaff({{ $person->id }})" @class([$tile, 'min-h-16', $on => $pinUserId === $person->id, $off => $pinUserId !== $person->id]) aria-pressed="{{ $pinUserId === $person->id ? 'true' : 'false' }}">
                        <span class="flex flex-col items-center gap-1 leading-tight">
                            <span class="text-center">{{ $person->name }}</span>
                            @if (in_array($person->id, $clockedIn, true))<span class="inline-flex items-center gap-1 text-xs font-semibold text-success"><span class="size-1.5 rounded-full bg-success"></span>{{ __('On shift') }}</span>@endif
                        </span>
                    </button>
                @empty
                    <p class="text-ink-soft">{{ __('No staff yet. Add team members under Team & settings → Staff.') }}</p>
                @endforelse
            </div>
            @if ($pinUserId)
                @if ($this->requiresPin())
                    @if (filled($this->pinMembership()?->pos_pin))
                        <form wire:submit="signIn" class="mt-6 flex flex-wrap items-end gap-3">
                            <label class="grid gap-1"><span class="font-medium">{{ __('PIN') }}</span>
                                <input type="password" inputmode="numeric" autocomplete="off" maxlength="6" wire:model="pin" class="input min-h-12 text-xl tracking-widest" autofocus>
                            </label>
                            <button type="submit" class="btn btn-primary min-h-12">{{ __('Sign in') }}</button>
                        </form>
                        @error('pin')<p class="mt-2 text-danger" role="alert">{{ $message }}</p>@enderror
                    @else
                        <p class="mt-6 text-danger" role="alert" data-no-pin>{{ __('Set a PIN for :name under Team & settings → Staff before they can sign in.', ['name' => $this->staff()->firstWhere('id', $pinUserId)?->name]) }}</p>
                    @endif
                @else
                    <button type="button" wire:click="takeOver" class="btn btn-primary mt-6 min-h-12">{{ __('Serve as :name', ['name' => $this->staff()->firstWhere('id', $pinUserId)?->name]) }}</button>
                @endif
                @if ($this->canClock())
                    <button type="button" wire:click="clock" class="btn btn-quiet mt-4 min-h-12"><x-ui.icon name="clock" class="size-4" />{{ $this->clockedIn() ? __('Clock out') : __('Clock in') }}</button>
                @endif
            @endif
        </section>
    @elseif ($session === null)
        <section class="m-auto w-full max-w-md p-6" aria-labelledby="open-reg">
            <h1 id="open-reg" class="text-2xl font-extrabold">{{ __('This register is closed') }}</h1>
            <p class="mt-1 text-ink-soft">{{ __('Count the cash drawer and open the till.') }}</p>
            <form wire:submit="openRegister" class="mt-4 flex flex-wrap items-end gap-3">
                <label class="grid gap-1"><span class="font-medium">{{ __('Opening float') }}</span><input type="number" step="0.01" min="0" wire:model="float" class="input min-h-12"></label>
                <button type="submit" class="btn btn-primary min-h-12">{{ __('Open register') }}</button>
            </form>
        </section>
    @else
        @include('filament.restaurant.pos._board', ['cols' => '38fr_30fr_32fr'])
    @endif

    @include('filament.restaurant.pos._modals')

    {{-- Close register + X/Z report --}}
    @if ($session)
        <div x-show="modal === 'close'" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-ink/40 p-4" role="dialog" aria-modal="true" aria-labelledby="close-title">
            @php($r = $this->sessionReport())
            <form wire:submit="closeRegister" class="grid w-full max-w-md gap-3 rounded-3xl bg-card p-5" x-on:click.outside="modal = null">
                <h2 id="close-title" class="text-xl font-bold">{{ __('Close register') }} · {{ __('X/Z report') }}</h2>
                <dl class="grid gap-1 rounded-xl bg-sunken p-3 text-sm">
                    <div class="flex justify-between"><dt>{{ __('Opening float') }}</dt><dd class="tabular-nums">{{ $money($r['float'] ?? 0) }}</dd></div>
                    <div class="flex justify-between"><dt>{{ __('Cash sales') }}</dt><dd class="tabular-nums">{{ $money($r['cash_sales'] ?? 0) }}</dd></div>
                    <div class="flex justify-between"><dt>{{ __('Cash refunds') }}</dt><dd class="tabular-nums">−{{ $money($r['cash_refunds'] ?? 0) }}</dd></div>
                    <div class="flex justify-between"><dt>{{ __('Paid in') }}</dt><dd class="tabular-nums">{{ $money($r['movements_in'] ?? 0) }}</dd></div>
                    <div class="flex justify-between"><dt>{{ __('Paid out') }}</dt><dd class="tabular-nums">−{{ $money($r['movements_out'] ?? 0) }}</dd></div>
                    <div class="flex justify-between border-t border-line pt-1 font-bold"><dt>{{ __('Expected in drawer') }}</dt><dd class="tabular-nums">{{ $money($r['expected'] ?? 0) }}</dd></div>
                    <div class="flex justify-between text-ink-soft"><dt>{{ __('Card payments') }}</dt><dd class="tabular-nums">{{ $money($r['card'] ?? 0) }}</dd></div>
                    <div class="flex justify-between text-ink-soft"><dt>{{ __('Tips') }}</dt><dd class="tabular-nums">{{ $money($r['tips'] ?? 0) }}</dd></div>
                    <div class="flex justify-between text-ink-soft"><dt>{{ __('Discounts') }}</dt><dd class="tabular-nums">−{{ $money($r['discounts'] ?? 0) }}</dd></div>
                    <div class="flex justify-between text-ink-soft"><dt>{{ __('Orders') }}</dt><dd class="tabular-nums">{{ $r['orders'] ?? 0 }}</dd></div>
                    @foreach (($r['sales_by_type'] ?? []) as $type => $amount)
                        <div class="flex justify-between text-ink-soft"><dt>{{ __(\Illuminate\Support\Str::of($type)->replace('_', ' ')->ucfirst()->toString()) }}</dt><dd class="tabular-nums">{{ $money($amount) }}</dd></div>
                    @endforeach
                </dl>
                <details class="rounded-xl border border-line p-2" x-data="{ denoms: @js($this->denominations()), counts: {}, sync() { let t = 0; for (const v of this.denoms) t += v * (parseInt(this.counts[v]) || 0); $wire.set('closeCount', (t / {{ 10 ** \App\Filament\Restaurant\Concerns\Money::decimals() }}).toFixed({{ \App\Filament\Restaurant\Concerns\Money::decimals() }})); } }">
                    <summary class="cursor-pointer font-medium">{{ __('Count by denomination (optional)') }}</summary>
                    <div class="mt-2 grid max-h-48 gap-1 overflow-y-auto">
                        @foreach ($this->denominations() as $v)
                            <label class="flex items-center justify-between gap-2"><span class="tabular-nums">{{ $money($v) }}</span>
                                <input type="number" min="0" inputmode="numeric" class="input min-h-10 w-24 text-end" wire:model="closeDenominations.{{ $v }}" x-model.number="counts['{{ $v }}']" x-on:input="sync()"></label>
                        @endforeach
                    </div>
                </details>
                <label class="grid gap-1"><span class="font-medium">{{ __('Counted cash') }}</span><input type="number" step="0.01" min="0" wire:model.live="closeCount" class="input min-h-12 text-xl" required></label>
                @php($expected = $r['expected'] ?? 0)
                <p class="flex justify-between font-semibold" x-data>{{ __('Difference') }}
                    <span class="tabular-nums" x-text="(() => { const c = Math.round((parseFloat($wire.closeCount || 0)) * {{ 10 ** \App\Filament\Restaurant\Concerns\Money::decimals() }}) - {{ $expected }}; return (c > 0 ? '+' : '') + window.posMoney(c); })()">—</span></p>
                <label class="grid gap-1"><span class="font-medium">{{ __('Note') }}</span><input type="text" wire:model="closeNotes" class="input min-h-11" maxlength="200"></label>
                @error('closeCount')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                <div class="flex gap-2"><button type="button" class="btn btn-quiet min-h-12 flex-1" x-on:click="modal = null">{{ __('Cancel') }}</button><button type="submit" class="btn btn-primary min-h-12 flex-1">{{ __('Close register') }}</button></div>
            </form>
        </div>
    @endif
</div>
