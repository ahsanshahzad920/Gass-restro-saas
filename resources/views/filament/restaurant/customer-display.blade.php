@php($s = $this->screen())
@php($money = fn ($m) => \App\Filament\Restaurant\Concerns\Money::format((int) $m))
<div class="flex h-dvh flex-col bg-paper p-8 text-ink"
    x-data="{ timer: null, start() { this.stop(); this.timer = setInterval(() => $wire.$refresh(), 2000) }, stop() { clearInterval(this.timer) } }"
    x-init="start()" x-on:visibilitychange.document="document.hidden ? stop() : ($wire.$refresh(), start())">
    <header class="flex items-center justify-between">
        <div class="flex items-center gap-3"><x-brand.mark class="size-10" /><span class="text-2xl font-extrabold">{{ tenant()->name }}</span></div>
        @if ($s['order'] ?? null)<span class="text-xl text-ink-soft">{{ __('Order #:n', ['n' => $s['order']['number']]) }}</span>@endif
    </header>

    @if ($s['paid'] ?? false)
        <div class="m-auto grid justify-items-center gap-4 text-center">
            <span class="grid size-24 place-items-center rounded-full bg-primary text-on-primary"><x-ui.icon name="check" class="size-12" /></span>
            <p class="text-5xl font-extrabold">{{ __('Thank you!') }}</p>
            @if (($s['change'] ?? 0) > 0)<p class="text-3xl">{{ __('Your change') }}: <strong class="tabular-nums">{{ $money($s['change']) }}</strong></p>@endif
        </div>
    @elseif (($s['lines'] ?? []) === [] && ! ($s['order'] ?? null))
        <div class="m-auto text-center"><x-scenes.menu class="mx-auto h-48" /><p class="mt-6 text-4xl font-extrabold">{{ __('Welcome') }}</p></div>
    @else
        <ul class="mt-8 min-h-0 flex-1 divide-y divide-line overflow-y-auto text-2xl">
            @foreach (($s['order']['items'] ?? []) as $item)
                <li class="flex justify-between gap-4 py-3"><span>{{ $item['quantity'] }} × {{ $item['name'] }}</span><span class="tabular-nums">{{ $money($item['total']) }}</span></li>
            @endforeach
            @foreach (($s['lines'] ?? []) as $line)
                <li class="flex justify-between gap-4 py-3"><span>{{ $line['quantity'] }} × {{ $line['name'] }}@if ($line['options'])<span class="block text-lg text-ink-soft">{{ implode(', ', $line['options']) }}</span>@endif</span><span class="tabular-nums">{{ $money($line['total']) }}</span></li>
            @endforeach
        </ul>
        <footer class="mt-6 flex items-baseline justify-between rounded-3xl bg-card p-6">
            <span class="text-3xl font-semibold">{{ ($s['order'] ?? null) ? __('To pay') : __('Total') }}</span>
            <span class="text-6xl font-extrabold text-primary-ink tabular-nums">{{ $money(($s['order'] ?? null) ? $s['order']['due'] + ($s['estimate'] ?? 0) : ($s['estimate'] ?? 0)) }}</span>
        </footer>
    @endif
</div>
