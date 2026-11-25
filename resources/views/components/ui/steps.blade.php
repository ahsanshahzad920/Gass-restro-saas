@props(['steps', 'current' => 1])
<ol {{ $attributes->class('grid gap-3 sm:grid-flow-col sm:auto-cols-fr') }}>
    @foreach ($steps as $text)
        @php($state = $loop->iteration <=> $current)
        <li class="flex items-center gap-3" @if ($state === 0) aria-current="step" @endif>
            <span class="grid size-9 shrink-0 place-items-center rounded-full font-display font-bold {{ $state < 0 ? 'bg-primary text-on-primary' : ($state === 0 ? 'bg-accent text-on-accent' : 'border-2 border-line-strong text-ink-soft') }}">@if ($state < 0)<x-ui.icon name="check" :label="__('Done')" />@else{{ $loop->iteration }}@endif</span>
            <span class="{{ $state === 0 ? 'font-bold' : 'text-ink-soft' }}">{{ $text }}</span>
        </li>
    @endforeach
</ol>
