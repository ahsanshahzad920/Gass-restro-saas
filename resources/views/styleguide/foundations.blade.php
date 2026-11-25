@use('App\Support\Design\Contrast')
@use('App\Support\Design\DesignTokens')
@php($semantic = ['Surfaces' => ['paper', 'card', 'sunken', 'line', 'line-strong'], 'Text' => ['ink', 'ink-soft', 'focus'], 'Primary' => ['primary', 'primary-hover', 'on-primary', 'primary-ink', 'primary-soft', 'on-primary-soft'], 'Accent' => ['accent', 'accent-hover', 'on-accent', 'accent-ink', 'accent-soft', 'on-accent-soft'], 'Danger' => ['danger', 'danger-hover', 'on-danger', 'danger-soft', 'on-danger-soft'], 'Charts' => ['chart-a', 'chart-b', 'chart-c', 'chart-d', 'chart-rest']])
<x-layouts.styleguide title="Foundations" :page="$page">
    <x-sg id="logo" title="Logo">
        <div class="grid gap-4 sm:grid-cols-3"><div class="panel grid place-items-center p-10"><x-brand class="text-3xl!" /></div><div class="grid place-items-center rounded-card bg-basil-900 p-10"><x-brand light class="text-3xl!" /></div><div class="panel sg-row justify-center p-10"><img src="{{ asset('brand/icon.svg') }}" alt="App icon" class="size-16"><img src="{{ asset('brand/icon.svg') }}" alt="" class="size-8"><img src="{{ asset('brand/icon.svg') }}" alt="" class="size-4"></div></div>
    </x-sg>
    <x-sg id="type" title="Type" note="Vazirmatn carries Arabic and Urdu in dashboards. Public sites use Nastaliq for Urdu unless the restaurant picks Vazirmatn.">
        <dl class="panel divide-y divide-line px-6">
            @foreach ([['Display', '56 / 1.05, 800', 'font-display text-[2.5rem] sm:text-[3.5rem] font-extrabold leading-[1.05] tracking-tight', 'Open for dinner'], ['Title 1', '36 / 1.12, 800', 'font-display text-4xl font-extrabold leading-[1.12] tracking-tight', 'Tonight at Saffron Table'], ['Title 2', '26 / 1.2, 700', 'font-display text-[1.625rem] font-bold leading-tight tracking-tight', 'From the coals'], ['Title 3', '20 / 1.3, 700', 'font-display text-xl font-bold leading-snug', 'Next bookings'], ['Figures', '40 / 1, 800', 'font-display text-[2.5rem] font-extrabold leading-none tabular-nums', '1,284'], ['Lead', '18 / 1.55', 'text-lg', 'Half a chicken off the coals, green chilli butter and charred lime.'], ['Body', '16 / 1.55', 'text-base', 'Orders placed after 22:30 are cooked when the kitchen opens tomorrow.'], ['Small', '14 / 1.5', 'text-sm text-ink-soft', 'Last changed by Amira at 18:04']] as [$name, $spec, $class, $sample])
                <div class="grid items-baseline gap-x-6 gap-y-1 py-5 sm:grid-cols-[11rem_minmax(0,1fr)]"><dt><span class="block font-semibold">{{ $name }}</span><span class="text-sm text-ink-soft" dir="ltr">{{ $spec }}</span></dt><dd class="min-w-0 break-words {{ $class }}">{{ $sample }}</dd></div>
            @endforeach
            <div class="grid items-baseline gap-x-6 py-5 sm:grid-cols-[11rem_minmax(0,1fr)]"><dt class="font-semibold">Arabic</dt><dd lang="ar" dir="rtl" class="text-[1.625rem] font-bold">قائمة الطعام جاهزة للطلب الآن</dd></div>
            <div class="grid items-baseline gap-x-6 py-5 sm:grid-cols-[11rem_minmax(0,1fr)]"><dt class="font-semibold">Urdu, dashboards</dt><dd lang="ur" dir="rtl" class="text-[1.625rem]">آج رات کا مینو آرڈر کے لیے تیار ہے</dd></div>
            <div class="grid items-baseline gap-x-6 py-5 sm:grid-cols-[11rem_minmax(0,1fr)]" style="--font-urdu: {{ \App\Enums\UrduFont::Nastaliq->stack() }}; --leading-urdu: 2.15"><dt class="font-semibold">Urdu, public sites</dt><dd lang="ur" dir="rtl" class="text-[1.625rem]">آج رات کا مینو آرڈر کے لیے تیار ہے</dd></div>
        </dl>
    </x-sg>
    <x-sg id="colour" title="Colour" note="Text needs 4.5 and borders, focus rings and chart marks need 3. A test fails the build if any pair drops below.">
        <div class="grid gap-6 lg:grid-cols-2">
            @foreach (['Light' => $tokens->light, 'Dark' => $tokens->dark] as $theme => $colours)
                <div class="rounded-[1.5rem] border p-6" style="background: {{ $colours['paper'] }}; color: {{ $colours['ink'] }}; border-color: {{ $colours['line'] }}">
                    <h3 class="text-xl font-bold">{{ $theme }}</h3>
                    @foreach ($semantic as $group => $names)
                        <h4 class="mt-5 font-semibold">{{ $group }}</h4>
                        <ul class="mt-2 grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">@foreach ($names as $name)<li class="flex min-w-0 items-center gap-2.5"><span class="size-9 shrink-0 rounded-xl border" style="background: {{ $colours[$name] }}; border-color: {{ $colours['line-strong'] }}"></span><span class="min-w-0 text-sm leading-tight"><span class="block break-words font-medium">{{ $name }}</span><span style="color: {{ $colours['ink-soft'] }}" dir="ltr">{{ $colours[$name] }}</span></span></li>@endforeach</ul>
                    @endforeach
                    <h4 class="mt-6 font-semibold">Measured contrast</h4>
                    <ul class="mt-2 grid gap-2 sm:grid-cols-2">@foreach (DesignTokens::TEXT_PAIRS as [$front, $back])<li class="flex items-center justify-between gap-2 rounded-lg px-3 py-1.5 text-sm" style="background: {{ $colours[$back] }}; color: {{ $colours[$front] }}"><span>{{ $front }} on {{ $back }}</span><b class="tabular-nums" dir="ltr">{{ number_format(Contrast::ratio($colours[$front], $colours[$back]), 1) }}</b></li>@endforeach</ul>
                </div>
            @endforeach
        </div>
    </x-sg>
</x-layouts.styleguide>
