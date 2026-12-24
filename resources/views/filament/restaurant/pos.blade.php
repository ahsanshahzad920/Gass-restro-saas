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

{{-- The current POS. The page class (Pos::getView) picks pos-new when "pos.new_ui" is on,
     so this view's single root element stays the Livewire component root. --}}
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
        if ($event.key === 'F4') { $event.preventDefault(); $wire.send(); }
        if ($event.key === 'Escape') { modal = null; $wire.set('editingItem', null); $wire.set('noteLine', null); }
    "
>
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
            <div class="relative" x-data="{ open: false }">
                <button type="button" x-on:click="open = ! open" class="grid size-10 place-items-center rounded-full bg-primary-soft font-bold text-on-primary-soft" title="{{ $user?->name }}" aria-haspopup="menu" x-bind:aria-expanded="open ? 'true' : 'false'" aria-label="{{ __('Account') }}">{{ \Illuminate\Support\Str::of((string) $user?->name)->explode(' ')->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}</button>
                <div x-show="open" x-cloak x-transition x-on:click.outside="open = false" x-on:keydown.escape.window="open = false" class="absolute end-0 top-12 z-50 w-56 rounded-xl border border-line bg-card p-2 text-ink shadow-lg" role="menu">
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
        <div class="m-6"><x-ui.alert tone="accent">{{ __('Add a register under Operations → Registers to start selling.') }}</x-ui.alert></div>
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
            <form wire:submit="openRegister" class="mt-4 flex flex-wrap items-end gap-3">
                <label class="grid gap-1"><span class="font-medium">{{ __('Opening float') }}</span><input type="number" step="0.01" min="0" wire:model="float" class="input min-h-12"></label>
                <button type="submit" class="btn btn-primary min-h-12">{{ __('Open register') }}</button>
            </form>
        </section>
    @else
        @include('filament.restaurant.pos._board')
    @endif

    @include('filament.restaurant.pos._modals')
</div>
