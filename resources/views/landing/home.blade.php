@php
    $c = fn (string $key): array => $sections->get($key)?->content ?? [];
    $has = fn (string $key): bool => $sections->has($key);
    $hero = $c('hero');
    $currencies = $plans->flatMap->prices->pluck('currency_code')->unique()->sort()->values()->all();
    // Whole amounts without decimals ("$29", "A$45"); cents only when there are some.
    $money = fn (int $minor, string $cur): string => preg_replace('/[.,]00(?=\D*$)/', '', (new \App\Support\Money\Money($minor, $cur))->format());
    // A screenshot on the public disk (cache-busted by file time) or a full URL.
    $img = function (?string $path): ?string {
        if ($path === null || $path === '') {
            return null;
        }
        if (str_starts_with($path, 'http')) {
            return $path;
        }
        $file = storage_path('app/public/'.$path);

        return is_file($file) ? \Illuminate\Support\Facades\Storage::disk('public')->url($path).'?v='.filemtime($file) : null;
    };
    $calc = collect($c('calculator')['items'] ?? [])->mapWithKeys(fn ($i) => [$i['title'] => (float) ($i['text'] ?? 0)]);
    $compare = $plans->firstWhere('is_popular', true) ?? $plans->first();
    $comparePrices = $compare ? $compare->prices->where('interval', \App\Enums\BillingInterval::Monthly)->mapWithKeys(fn ($p) => [$p->currency_code => $p->amount_minor / 100])->all() : [];
    $symbols = collect($currencies)->mapWithKeys(fn ($cur) => [$cur => \App\Models\Currency::query()->find($cur)?->symbol ?? $cur])->all();
    $cardFeatures = $features->where('type', 'flag')->sortBy('sort')->take(6);
    $check = '<svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>';
    $cross = '<svg viewBox="0 0 24 24" class="mt-0.5 size-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><path d="M7 7l10 10M17 7 7 17"/></svg>';

    $templates = collect($c('templates')['items'] ?? []);
    if ($templates->isEmpty()) {
        $templates = collect($themes)->map(fn ($t) => ['key' => $t->key, 'title' => $t->name, 'text' => $t->description])->values();
    }

    $jsonLd = [['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $settings->get('platform.legal_name') ?: config('app.name'), 'url' => url('/')] + array_filter(['email' => $settings->get('platform.support_email')])];
    if ($plans->isNotEmpty()) {
        $jsonLd[] = ['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => config('app.name'), 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web',
            'offers' => $plans->flatMap(fn ($plan) => $plan->prices->where('interval', \App\Enums\BillingInterval::Monthly)->map(fn ($p) => ['@type' => 'Offer', 'name' => $plan->name, 'price' => $p->amount()->toDecimal(), 'priceCurrency' => $p->currency_code]))->values()->all()];
    }
    if ($has('faq') && $faqs->isNotEmpty()) {
        $jsonLd[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faqs->map(fn ($f) => ['@type' => 'Question', 'name' => $f->question, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f->answer]])->values()->all()];
    }
@endphp
<x-landing.layout :settings="$settings" :pages="$pages" :footer="$sections->get('footer')" :json-ld="$jsonLd">
<div x-data="{ yearly: false }">

    {{-- Hero --}}
    @if ($has('hero') && ($hero['title'] ?? '') !== '')
        <section class="lp-grain overflow-hidden" aria-labelledby="hero-title">
            <div class="lp-container grid items-center gap-12 py-14 lg:grid-cols-[1.05fr_1fr] lg:py-20">
                <div>
                    @if (! empty($hero['eyebrow']))<p class="lp-eyebrow"><span class="size-2 rounded-full bg-tomato" aria-hidden="true"></span>{{ $hero['eyebrow'] }}</p>@endif
                    <h1 id="hero-title" class="mt-4 text-[2.5rem] font-extrabold leading-[1.04] sm:text-6xl">{{ $hero['title'] }}</h1>
                    @if (! empty($hero['subtitle']))<p class="lp-lead mt-5 max-w-xl text-lg">{{ $hero['subtitle'] }}</p>@endif
                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="{{ $hero['cta_url'] ?? route('signup') }}" class="lp-btn lp-btn-primary">{{ $hero['cta_label'] ?? __('Start free trial') }} <span aria-hidden="true">→</span></a>
                        @if (! empty($hero['secondary_label']))<a href="{{ $hero['secondary_url'] ?? '#pricing' }}" class="lp-btn lp-btn-ghost">{{ $hero['secondary_label'] }}</a>@endif
                    </div>
                    @if (! empty($hero['items']))
                        <ul class="mt-7 flex flex-wrap gap-x-6 gap-y-2 text-sm font-semibold text-ink-soft">
                            @foreach ($hero['items'] as $point)<li class="flex items-center gap-2"><span class="text-basil">{!! $check !!}</span>{{ $point['title'] }}</li>@endforeach
                        </ul>
                    @endif
                </div>

                <div class="relative mx-auto w-full max-w-xl" aria-hidden="true">
                    <div class="absolute -inset-6 -z-10 rounded-[2.5rem] bg-tomato-100/70 blur-2xl"></div>
                    @include('landing.partials.browser', ['src' => $img($hero['image'] ?? null) ?? collect($themes)->first()?->previewUrl(), 'host' => 'yourrestaurant.'.config('dinein.central_domain'), 'eager' => true])
                    <div class="absolute -bottom-6 -start-3 w-52 rounded-2xl border border-line bg-white p-4 shadow-xl sm:-start-8">
                        <p class="flex items-center gap-2 text-xs font-bold uppercase tracking-wide text-basil"><span class="size-2 animate-pulse rounded-full bg-basil motion-reduce:animate-none"></span>{{ __('New order') }}</p>
                        <p class="mt-2 font-display text-lg font-extrabold">{{ __('Pickup · 2 items') }}</p>
                        <p class="text-sm text-ink-soft">{{ __('Paid online · ready in 20 min') }}</p>
                    </div>
                </div>
            </div>
        </section>
    @endif

    {{-- Works with --}}
    @if ($has('integrations') && ! empty($c('integrations')['items']))
        <section class="border-y border-line bg-white" aria-labelledby="works-title">
            <div class="lp-container flex flex-col items-center gap-4 py-7 md:flex-row md:gap-10">
                <h2 id="works-title" class="shrink-0 text-sm font-bold uppercase tracking-widest text-ink-soft">{{ $c('integrations')['title'] ?? __('Works with') }}</h2>
                <ul class="flex flex-wrap items-center justify-center gap-x-8 gap-y-3 md:justify-start">
                    @foreach ($c('integrations')['items'] as $brand)
                        <li class="font-display text-xl font-extrabold tracking-tight text-ink/55">{{ $brand['title'] }}</li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- How it works --}}
    @if ($has('how_it_works') && ! empty($c('how_it_works')['items']))
        @php($s = $c('how_it_works'))
        <section class="lp-section" aria-labelledby="how-title">
            <div class="lp-container">
                <div class="max-w-2xl">
                    @if (! empty($s['eyebrow']))<p class="lp-eyebrow">{{ $s['eyebrow'] }}</p>@endif
                    <h2 id="how-title" class="lp-h2 mt-3">{{ $s['title'] ?? __('How it works') }}</h2>
                    @if (! empty($s['subtitle']))<p class="lp-lead mt-4">{{ $s['subtitle'] }}</p>@endif
                </div>
                <ol class="mt-12 grid gap-5 md:grid-cols-3">
                    @foreach ($s['items'] as $n => $step)
                        <li class="lp-card relative p-6">
                            <span class="grid size-11 place-items-center rounded-full bg-tomato-50 font-display text-lg font-extrabold text-tomato-700">{{ $n + 1 }}</span>
                            <h3 class="mt-5 text-xl font-bold">{{ $step['title'] }}</h3>
                            @if (! empty($step['text']))<p class="mt-2 text-ink-soft">{{ $step['text'] }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>
    @endif

    {{-- Feature showcase: real screenshots of the product, alternating sides. --}}
    @if ($has('showcase') && ! empty($c('showcase')['items']))
        @php($s = $c('showcase'))
        <section id="features" class="lp-section bg-white" aria-labelledby="showcase-title">
            <div class="lp-container">
                <div class="mx-auto max-w-2xl text-center">
                    @if (! empty($s['eyebrow']))<p class="lp-eyebrow">{{ $s['eyebrow'] }}</p>@endif
                    <h2 id="showcase-title" class="lp-h2 mt-3">{{ $s['title'] ?? __('Features') }}</h2>
                </div>
                <div class="mt-14 grid gap-20 lg:gap-28">
                    @foreach ($s['items'] as $n => $row)
                        @php($one = $img($row['image'] ?? null))
                        @php($two = $img($row['image_2'] ?? null))
                        <article class="grid items-center gap-10 lg:grid-cols-[1.25fr_1fr] lg:gap-16">
                            <div @class(['relative', 'lg:order-2' => $n % 2 === 1]) aria-hidden="true">
                                @if (($row['key'] ?? '') === 'qr')
                                    <div class="relative mx-auto flex max-w-md items-center justify-center rounded-[2rem] bg-ink px-6 py-10 sm:py-12">
                                        @include('landing.partials.phone', ['src' => $one])
                                        <p class="absolute end-3 top-8 hidden rotate-3 rounded-xl bg-tomato px-3 py-2 text-sm font-bold text-white shadow-lg sm:block">{{ __('Table 7 · Call waiter') }}</p>
                                    </div>
                                @else
                                    @include('landing.partials.browser', ['src' => $one, 'host' => ($row['key'] ?? '') === 'pos' ? config('dinein.central_domain').'/manage/pos' : 'yourrestaurant.'.config('dinein.central_domain').'/order'])
                                    @if ($two)
                                        <div class="absolute -bottom-8 -end-2 w-1/2 overflow-hidden rounded-xl border-4 border-white shadow-2xl sm:-end-6">
                                            <img src="{{ $two }}" alt="" class="block w-full" loading="lazy" width="720" height="450">
                                        </div>
                                    @endif
                                @endif
                            </div>
                            <div>
                                <h3 class="text-3xl font-extrabold leading-tight sm:text-4xl">{{ $row['title'] }}</h3>
                                <ul class="mt-6 grid gap-3 text-lg">
                                    @foreach (array_filter(array_map('trim', explode("\n", (string) ($row['text'] ?? '')))) as $benefit)
                                        <li class="flex gap-3"><span class="mt-1 grid size-6 shrink-0 place-items-center rounded-full bg-tomato-50 text-tomato-700">{!! $check !!}</span>{{ $benefit }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- And everything else --}}
    @if ($has('features') && ! empty($c('features')['items']))
        @php($s = $c('features'))
        <section @if (! $has('showcase')) id="features" @endif class="lp-section" aria-labelledby="features-title">
            <div class="lp-container">
                <div class="max-w-2xl">
                    @if (! empty($s['eyebrow']))<p class="lp-eyebrow">{{ $s['eyebrow'] }}</p>@endif
                    <h2 id="features-title" class="lp-h2 mt-3">{{ $s['title'] ?? __('Features') }}</h2>
                    @if (! empty($s['subtitle']))<p class="lp-lead mt-4">{{ $s['subtitle'] }}</p>@endif
                </div>
                <ul class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($s['items'] as $feature)
                        <li class="rounded-2xl border border-line bg-white p-6">
                            <span class="grid size-11 place-items-center rounded-xl bg-ink text-white">
                                @if (file_exists(resource_path('svg/lucide/'.($feature['icon'] ?? 'sparkles').'.svg'))){{ svg('lucide-'.($feature['icon'] ?? 'sparkles'), 'size-5', ['aria-hidden' => 'true']) }}@endif
                            </span>
                            <h3 class="mt-4 text-lg font-bold">{{ $feature['title'] }}</h3>
                            @if (! empty($feature['text']))<p class="mt-2 text-ink-soft">{{ $feature['text'] }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Website templates: hovering (or focusing) a card scrolls the whole page inside the frame. --}}
    @if ($has('templates') && $templates->isNotEmpty())
        @php($s = $c('templates'))
        <section id="templates" class="lp-section bg-white" aria-labelledby="templates-title">
            <div class="lp-container">
                <div class="max-w-2xl">
                    @if (! empty($s['eyebrow']))<p class="lp-eyebrow">{{ $s['eyebrow'] }}</p>@endif
                    <h2 id="templates-title" class="lp-h2 mt-3">{{ $s['title'] ?? __('Website templates') }}</h2>
                    @if (! empty($s['subtitle']))<p class="lp-lead mt-4">{{ $s['subtitle'] }}</p>@endif
                </div>
                <ul class="mt-12 grid gap-6 md:grid-cols-3">
                    @foreach ($templates as $t)
                        @php($full = $img($t['image_2'] ?? null) ?? $img($t['image'] ?? null) ?? (isset($themes[$t['key'] ?? '']) ? $themes[$t['key']]->previewUrl() : null))
                        <li class="lp-card group flex flex-col overflow-hidden">
                            <div class="border-b border-line bg-paper p-2.5">
                                <div class="flex gap-1.5 pb-2" aria-hidden="true"><span class="size-2 rounded-full bg-tomato/60"></span><span class="size-2 rounded-full bg-line"></span><span class="size-2 rounded-full bg-line"></span></div>
                                <div class="aspect-[4/3] overflow-hidden rounded-md bg-white">
                                    @if ($full)<img src="{{ $full }}" alt="{{ __(':theme website template', ['theme' => $t['title']]) }}" loading="lazy" width="1440" height="1080"
                                        class="size-full object-cover object-top transition-[object-position] duration-[9000ms] ease-linear group-hover:object-bottom group-focus-within:object-bottom motion-reduce:transition-none">@endif
                                </div>
                            </div>
                            <div class="flex grow flex-col p-5">
                                <h3 class="text-lg font-bold">{{ $t['title'] }}</h3>
                                @if (! empty($t['text']))<p class="mt-2 grow text-sm leading-relaxed text-ink-soft">{{ $t['text'] }}</p>@endif
                                @if (! empty($t['url']))<a href="{{ $t['url'] }}" target="_blank" rel="noopener" class="lp-btn lp-btn-ghost mt-5 !min-h-11 self-start text-sm">{{ __('View live demo') }} <span aria-hidden="true">↗</span><span class="sr-only">({{ __('opens in a new tab') }})</span></a>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Commission calculator --}}
    @if ($has('calculator') && $comparePrices !== [])
        @php($s = $c('calculator'))
        <section class="lp-section bg-ink text-white" aria-labelledby="calc-title"
            x-data="{ orders: @js($calc['orders'] ?? null), average: @js($calc['average'] ?? null), rate: @js($calc['commission'] ?? null), prices: @js($comparePrices), symbols: @js($symbols),
                get fees() { return (+this.orders || 0) * (+this.average || 0) * ((+this.rate || 0) / 100) },
                get plan() { return this.prices[$store.lp.currency] ?? Object.values(this.prices)[0] },
                get saved() { return Math.max(0, this.fees - this.plan) },
                fmt(v) { return (this.symbols[$store.lp.currency] ?? '') + Math.round(v).toLocaleString() } }">
            <div class="lp-container grid gap-10 lg:grid-cols-2 lg:items-center">
                <div>
                    @if (! empty($s['eyebrow']))<p class="lp-eyebrow !text-tomato-100">{{ $s['eyebrow'] }}</p>@endif
                    <h2 id="calc-title" class="lp-h2 mt-3">{{ $s['title'] ?? __('What do commissions cost you?') }}</h2>
                    @if (! empty($s['subtitle']))<p class="mt-4 text-lg leading-relaxed text-white/80">{{ $s['subtitle'] }}</p>@endif
                </div>
                <div class="rounded-3xl bg-white p-6 text-ink sm:p-8">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <label class="grid gap-1.5 text-sm font-semibold">{{ __('Orders a month') }}<input type="number" min="0" inputmode="numeric" x-model="orders" class="lp-input"></label>
                        <label class="grid gap-1.5 text-sm font-semibold">{{ __('Average order') }}<input type="number" min="0" step="0.5" inputmode="decimal" x-model="average" class="lp-input"></label>
                        <label class="grid gap-1.5 text-sm font-semibold">{{ __('Commission %') }}<input type="number" min="0" max="100" step="0.5" inputmode="decimal" x-model="rate" class="lp-input"></label>
                    </div>
                    <p class="mt-2 text-xs text-ink-soft">{{ __('Enter your own numbers. The commission rate is what your delivery app charges you today.') }}</p>
                    <dl class="mt-6 grid gap-3 rounded-2xl bg-paper p-5" aria-live="polite">
                        <div class="flex items-baseline justify-between gap-4"><dt class="text-ink-soft">{{ __('Commission a month') }}</dt><dd class="font-display text-xl font-extrabold" x-text="fmt(fees)"></dd></div>
                        <div class="flex items-baseline justify-between gap-4"><dt class="text-ink-soft">{{ __(':plan plan a month', ['plan' => $compare->name]) }}</dt><dd class="font-display text-xl font-extrabold" x-text="fmt(plan)"></dd></div>
                        <div class="flex items-baseline justify-between gap-4 border-t border-line pt-3"><dt class="font-semibold">{{ __('You keep') }}</dt><dd class="font-display text-3xl font-extrabold text-tomato-700" x-text="fmt(saved)"></dd></div>
                    </dl>
                    <p class="mt-3 text-xs text-ink-soft">{{ __('Card or PayPal processing fees from your payment provider still apply. We take no share of your orders.') }}</p>
                </div>
            </div>
        </section>
    @endif

    {{-- Pricing: every card lists the same six features (✓ or a muted ✕), so the cards line up. --}}
    @if ($has('pricing') && $plans->isNotEmpty())
        @php($s = $c('pricing'))
        <section id="pricing" class="lp-section" aria-labelledby="pricing-title">
            <div class="lp-container">
                <div class="mx-auto max-w-2xl text-center">
                    @if (! empty($s['eyebrow']))<p class="lp-eyebrow">{{ $s['eyebrow'] }}</p>@endif
                    <h2 id="pricing-title" class="lp-h2 mt-3">{{ $s['title'] ?? __('Simple pricing') }}</h2>
                    @if (! empty($s['subtitle']))<p class="lp-lead mt-4">{{ $s['subtitle'] }}</p>@endif
                    <div class="mt-7 flex flex-wrap items-center justify-center gap-3">
                        <div class="lp-toggle" role="group" aria-label="{{ __('Billing period') }}">
                            <button type="button" :aria-pressed="(!yearly).toString()" @click="yearly = false">{{ __('Monthly') }}</button>
                            <button type="button" :aria-pressed="yearly.toString()" @click="yearly = true">{{ __('Yearly') }} <span class="ms-1 text-xs text-basil" :class="yearly && '!text-white'">{{ __('2 months free') }}</span></button>
                        </div>
                        @if (count($currencies) > 1)
                            <div class="lp-toggle" role="group" aria-label="{{ __('Currency') }}">
                                @foreach ($currencies as $cur)<button type="button" :aria-pressed="($store.lp.currency === '{{ $cur }}').toString()" @click="$store.lp.set('{{ $cur }}')">{{ $cur }}</button>@endforeach
                            </div>
                        @endif
                    </div>
                </div>
                <div class="mt-12 grid gap-5 lg:grid-cols-3">
                    @foreach ($plans as $plan)
                        <article @class(['relative flex flex-col rounded-3xl border p-7', 'border-ink bg-ink text-white shadow-2xl' => $plan->is_popular, 'lp-card' => ! $plan->is_popular])>
                            @if ($plan->is_popular)<p class="absolute -top-3 start-7 rounded-full bg-tomato px-3 py-1 text-xs font-bold uppercase tracking-wide text-white">{{ __('Most popular') }}</p>@endif
                            <h3 class="text-2xl font-extrabold">{{ $plan->name }}</h3>
                            <p @class(['mt-2 min-h-10 text-sm', 'text-white/75' => $plan->is_popular, 'text-ink-soft' => ! $plan->is_popular])>{{ $plan->tagline }}</p>
                            <div class="mt-5 min-h-20">
                                @foreach ($plan->prices as $price)
                                    @continue($price->interval === \App\Enums\BillingInterval::Lifetime)
                                    @php($isYearly = $price->interval === \App\Enums\BillingInterval::Yearly)
                                    <div x-show="$store.lp.currency === '{{ $price->currency_code }}' && yearly === {{ $isYearly ? 'true' : 'false' }}" @if (! ($price->currency_code === 'USD' && ! $isYearly)) x-cloak @endif>
                                        <p class="font-display text-5xl font-extrabold">{{ $isYearly ? $money((int) round($price->amount_minor / 12), $price->currency_code) : $money($price->amount_minor, $price->currency_code) }}<span class="text-base font-semibold opacity-70"> / {{ __('month') }}</span></p>
                                        <p class="mt-1 text-sm opacity-75">{{ $isYearly ? __('Billed :amount a year', ['amount' => $money($price->amount_minor, $price->currency_code)]) : __('Billed monthly') }}</p>
                                    </div>
                                @endforeach
                            </div>
                            <ul class="mt-6 grid gap-2.5 text-[0.9375rem]">
                                @foreach ($cardFeatures as $f)
                                    @if ($f->valueFor($plan))
                                        <li class="flex gap-2.5"><span @class(['text-tomato-100' => $plan->is_popular, 'text-basil' => ! $plan->is_popular])>{!! $check !!}</span>{{ $f->name }}</li>
                                    @else
                                        <li @class(['flex gap-2.5', 'text-white/40' => $plan->is_popular, 'text-ink-soft/55' => ! $plan->is_popular])><span>{!! $cross !!}</span><span><span class="sr-only">{{ __('Not included:') }} </span>{{ $f->name }}</span></li>
                                    @endif
                                @endforeach
                            </ul>
                            <div class="mt-auto pt-8">
                                <a href="{{ route('signup', ['plan' => $plan->key]) }}" x-bind:href="'{{ route('signup') }}?plan={{ $plan->key }}&interval=' + (yearly ? 'yearly' : 'monthly') + '&currency=' + $store.lp.currency"
                                    @class(['lp-btn w-full', 'lp-btn-primary' => $plan->is_popular, 'lp-btn-ghost' => ! $plan->is_popular])>{{ __('Start :days-day free trial', ['days' => $plan->trial_days ?: 14]) }}</a>
                            </div>
                        </article>
                    @endforeach
                </div>

                <details class="lp-card mt-10 overflow-hidden">
                    <summary class="cursor-pointer list-none p-5 text-center font-bold">{{ __('Compare every feature') }} <span aria-hidden="true">▾</span></summary>
                    <div class="overflow-x-auto border-t border-line">
                        <table class="w-full min-w-[34rem] text-sm">
                            <caption class="sr-only">{{ __('Plan comparison') }}</caption>
                            <thead><tr class="border-b border-line"><th scope="col" class="p-4 text-start">{{ __('Feature') }}</th>@foreach ($plans as $plan)<th scope="col" class="p-4 text-center">{{ $plan->name }}</th>@endforeach</tr></thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($features as $f)
                                    <tr>
                                        <th scope="row" class="p-4 text-start font-medium">{{ $f->name }}</th>
                                        @foreach ($plans as $plan)
                                            @php($v = $f->valueFor($plan))
                                            <td class="p-4 text-center">
                                                @if ($f->isLimit()){{ $v === null ? __('Unlimited') : number_format($v) }}
                                                @elseif ($v)<span class="inline-flex text-basil">{!! $check !!}</span><span class="sr-only">{{ __('Included') }}</span>
                                                @else<span aria-hidden="true" class="text-ink-soft">—</span><span class="sr-only">{{ __('Not included') }}</span>@endif
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        </section>
    @endif

    {{-- Restaurants on the platform: only those that agreed, never demo restaurants on a live site. --}}
    @if ($has('restaurants') && $restaurants !== [])
        @php($s = $c('restaurants'))
        <section class="lp-section bg-white" aria-labelledby="restaurants-title">
            <div class="lp-container">
                <h2 id="restaurants-title" class="lp-h2">{{ $s['title'] ?? __('Restaurants on the platform') }}</h2>
                @if (! empty($s['subtitle']))<p class="lp-lead mt-4 max-w-2xl">{{ $s['subtitle'] }}</p>@endif
                <ul class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($restaurants as $r)
                        <li class="lp-card relative flex flex-col overflow-hidden">
                            <div class="relative aspect-[16/10] overflow-hidden bg-gradient-to-br from-tomato-100 to-paper">
                                @if ($r['cover'])<img src="{{ $r['cover'] }}" alt="" class="absolute inset-0 size-full object-cover" loading="lazy">@endif
                                @if ($r['demo'])<span class="absolute start-3 top-3 rounded-full bg-ink px-2.5 py-1 text-xs font-bold uppercase tracking-wide text-white">{{ __('Demo') }}</span>@endif
                            </div>
                            <div class="flex grow flex-col p-5 pt-0">
                                <span class="relative -mt-7 grid size-14 place-items-center overflow-hidden rounded-2xl border-4 border-white bg-tomato-50 font-display text-xl font-extrabold text-tomato-700 shadow">
                                    @if ($r['logo'])<img src="{{ $r['logo'] }}" alt="" class="size-full object-cover">@else{{ mb_substr($r['name'], 0, 1) }}@endif
                                </span>
                                <h3 class="mt-3 text-lg font-bold">{{ $r['name'] }}</h3>
                                <p class="grow text-sm text-ink-soft">{{ implode(' · ', array_filter([$r['city'], $r['theme']])) }}</p>
                                <a href="{{ $r['url'] }}" target="_blank" rel="noopener" class="mt-4 font-bold text-tomato-700 after:absolute after:inset-0">{{ __('Visit website') }} <span aria-hidden="true">↗</span><span class="sr-only">({{ __('opens in a new tab') }})</span></a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Testimonials: only real, approved quotes. --}}
    @if ($has('testimonials') && $testimonials->isNotEmpty())
        @php($s = $c('testimonials'))
        <section class="lp-section" aria-labelledby="quotes-title">
            <div class="lp-container">
                <h2 id="quotes-title" class="lp-h2">{{ $s['title'] ?? __('What owners say') }}</h2>
                <ul class="mt-10 grid gap-5 md:grid-cols-3">
                    @foreach ($testimonials as $t)
                        <li><figure class="lp-card flex h-full flex-col gap-5 p-6">
                            <blockquote class="grow text-lg leading-relaxed">“{{ $t->quote }}”</blockquote>
                            <figcaption><span class="block font-bold">{{ $t->author_name }}</span>@if ($t->author_role)<span class="text-sm text-ink-soft">{{ $t->author_role }}</span>@endif</figcaption>
                        </figure></li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- FAQ --}}
    @if ($has('faq') && $faqs->isNotEmpty())
        @php($s = $c('faq'))
        <section id="faq" class="lp-section" aria-labelledby="faq-title">
            <div class="lp-container grid gap-10 lg:grid-cols-[1fr_1.6fr]">
                <div>
                    <h2 id="faq-title" class="lp-h2">{{ $s['title'] ?? __('Questions') }}</h2>
                    @if (! empty($s['subtitle']))<p class="lp-lead mt-4">{{ $s['subtitle'] }}</p>@endif
                </div>
                <div class="divide-y divide-line border-y border-line">
                    @foreach ($faqs as $faq)
                        <details class="group py-5">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-lg font-bold">{{ $faq->question }}<span class="grid size-8 shrink-0 place-items-center rounded-full border border-line transition group-open:rotate-45" aria-hidden="true">+</span></summary>
                            <p class="mt-3 leading-relaxed text-ink-soft">{{ $faq->answer }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- Blog --}}
    @if ($has('blog') && $posts->isNotEmpty())
        @php($s = $c('blog'))
        <section class="lp-section bg-white" aria-labelledby="blog-title">
            <div class="lp-container">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <h2 id="blog-title" class="lp-h2">{{ $s['title'] ?? __('From the blog') }}</h2>
                    <a href="{{ route('blog') }}" class="font-bold text-tomato-700 underline-offset-4 hover:underline">{{ __('All articles') }} →</a>
                </div>
                <ul class="mt-10 grid gap-5 md:grid-cols-3">
                    @foreach ($posts as $post)@include('landing.partials.post-card', ['post' => $post])@endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Final call to action --}}
    @if ($has('cta') && ($c('cta')['title'] ?? '') !== '')
        @php($s = $c('cta'))
        <section class="lp-section" aria-labelledby="cta-title">
            <div class="lp-container">
                <div class="overflow-hidden rounded-[2rem] bg-tomato-700 px-6 py-14 text-center text-white sm:px-12">
                    <h2 id="cta-title" class="lp-h2 mx-auto max-w-2xl">{{ $s['title'] }}</h2>
                    @if (! empty($s['subtitle']))<p class="mx-auto mt-4 max-w-xl text-lg text-white/85">{{ $s['subtitle'] }}</p>@endif
                    <a href="{{ $s['cta_url'] ?? route('signup') }}" class="lp-btn lp-btn-light mt-8">{{ $s['cta_label'] ?? __('Start free trial') }} <span aria-hidden="true">→</span></a>
                </div>
            </div>
        </section>
    @endif
</div>
</x-landing.layout>
