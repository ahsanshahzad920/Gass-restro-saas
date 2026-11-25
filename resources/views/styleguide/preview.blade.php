@use('App\Support\Design\Contrast')
@use('App\Support\Design\DesignTokens')
@php
    $semantic = [
        'Surfaces' => ['paper', 'card', 'sunken', 'line', 'line-strong'],
        'Text' => ['ink', 'ink-soft', 'focus'],
        'Primary' => ['primary', 'primary-hover', 'on-primary', 'primary-soft', 'on-primary-soft'],
        'Accent' => ['accent', 'on-accent', 'accent-soft', 'on-accent-soft'],
        'Danger' => ['danger', 'danger-hover', 'on-danger', 'danger-soft', 'on-danger-soft'],
    ];
    $shape = [
        'ring' => '<circle cx="6" cy="6" r="4.2" fill="none" stroke="currentColor" stroke-width="2.4"/>',
        'half' => '<circle cx="6" cy="6" r="4.6" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M6 1.4a4.6 4.6 0 0 1 0 9.2Z" fill="currentColor"/>',
        'late' => '<path d="M6 1 11.4 11H.6Z" fill="currentColor"/>',
    ];
@endphp
<!DOCTYPE html>
<html lang="en" dir="ltr" data-theme="light" class="sg">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Design preview | {{ config('app.name') }}</title>
    @vite(['resources/css/styleguide.css', 'resources/js/styleguide.js'])
</head>
<body class="antialiased">
    <header class="sticky top-0 z-30 border-b border-line bg-paper/95 backdrop-blur">
        <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-3 sm:px-8">
            <x-brand />
            <div class="flex flex-wrap gap-3">
                <div class="switcher" role="group" aria-label="Theme">
                    <button type="button" data-set="theme" value="light" aria-pressed="true"><x-icon name="sun" class="size-4" />Light</button>
                    <button type="button" data-set="theme" value="dark" aria-pressed="false"><x-icon name="moon" class="size-4" />Dark</button>
                </div>
                <div class="switcher" role="group" aria-label="Direction">
                    <button type="button" data-set="dir" value="ltr" aria-pressed="true">LTR</button>
                    <button type="button" data-set="dir" value="rtl" aria-pressed="false">RTL</button>
                </div>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-6xl px-4 py-12 sm:px-8">
        <h1 class="text-5xl font-extrabold sm:text-6xl">Design preview</h1>
        <p class="mt-4 max-w-2xl text-lg text-ink-soft">The pieces that set the look of {{ config('app.name') }}. Switch theme and direction above, then move through the page with the Tab key.</p>

        <div class="sg-grid mt-16">
            <section aria-labelledby="sidebar-title">
                <h2 id="sidebar-title" class="sg-title">Dashboard sidebar, card and table</h2>
                <p class="mt-2 max-w-2xl text-ink-soft">The cloche from the logo fills as service goes on. The current page is a kitchen docket, punched at both ends.</p>
                <div class="mt-8 grid grid-cols-[minmax(0,1fr)] items-start gap-6 lg:grid-cols-[17.5rem_minmax(0,1fr)]">
                    <div class="side">
                        <div class="px-2 pt-1 text-center">
                            <svg viewBox="0 0 220 128" class="w-full" role="img" aria-label="Dinner service is 64 percent done">
                                <circle cx="110" cy="13" r="8" class="fill-accent" />
                                <path d="M24 112a86 86 0 0 1 172 0" fill="none" stroke="var(--color-line)" stroke-width="16" stroke-linecap="round" pathLength="100" />
                                <path d="M24 112a86 86 0 0 1 172 0" fill="none" stroke="var(--color-accent)" stroke-width="16" stroke-linecap="round" pathLength="100" stroke-dasharray="64 100" />
                                <path d="M8 124h204" stroke="var(--color-ink)" stroke-width="5" stroke-linecap="round" />
                                <text x="110" y="78" text-anchor="middle" class="fill-ink font-display" font-size="30" font-weight="800">1h 48m</text>
                                <text x="110" y="101" text-anchor="middle" class="fill-ink-soft" font-size="15" font-weight="500">left in dinner</text>
                            </svg>
                        </div>
                        <button type="button" class="btn btn-quiet mt-4 justify-start! font-medium text-ink-soft!"><x-icon name="search" class="size-4" />Find or go to<kbd class="ms-auto rounded-md border border-line bg-sunken px-1.5 text-xs" dir="ltr">Ctrl K</kbd></button>
                        <nav aria-label="Example" class="mt-4">
                            <a href="#sidebar-title" aria-current="page"><x-icon name="bell-ring" />Orders<b aria-label="7 open">7</b></a>
                            <a href="#sidebar-title"><x-icon name="chef-hat" />Kitchen<b aria-label="4 cooking">4</b></a>
                            <a href="#sidebar-title"><x-icon name="armchair" />Tables</a>
                            <a href="#sidebar-title"><x-icon name="calendar-clock" />Bookings<b aria-label="2 new">2</b></a>
                            <hr>
                            <a href="#sidebar-title"><x-icon name="book-open" />Menu</a>
                            <a href="#sidebar-title"><x-icon name="users" />Guests</a>
                            <a href="#sidebar-title"><x-icon name="chart-no-axes-column" />Numbers</a>
                            <a href="#sidebar-title"><x-icon name="panels-top-left" />Website</a>
                        </nav>
                        <div class="mt-6 flex items-center gap-3 rounded-2xl bg-card p-3">
                            <span class="grid size-10 shrink-0 place-items-center rounded-full bg-accent-soft font-bold text-on-accent-soft" aria-hidden="true">AK</span>
                            <p class="min-w-0 leading-tight"><span class="block truncate font-semibold">Saffron Table</span><span class="text-sm text-ink-soft">Amira, owner</span></p>
                        </div>
                    </div>

                    <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-6">
                        <article class="panel p-6">
                            <div class="flex flex-wrap items-baseline justify-between gap-3">
                                <h3 class="text-xl font-bold">Next bookings</h3>
                                <p class="text-ink-soft">14 guests before 21:00</p>
                            </div>
                            <ul class="mt-5 divide-y divide-line">
                                @foreach ([['19:15', 'Farah Siddiqui', 'Window table, birthday', 4], ['19:40', 'Tom Adeyemi', 'Two high chairs', 6], ['20:30', 'Lena Fischer', 'Nut allergy', 4]] as [$time, $name, $note, $size])
                                    <li class="flex items-center gap-4 py-3.5">
                                        <time class="w-14 font-display text-lg font-bold tabular-nums" dir="ltr">{{ $time }}</time>
                                        <p class="min-w-0 grow leading-snug"><span class="block font-semibold">{{ $name }}</span><span class="text-ink-soft">{{ $note }}</span></p>
                                        <span class="flex items-center gap-1.5 font-semibold tabular-nums"><x-icon name="users" class="size-4 text-ink-soft" label="Guests" />{{ $size }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn btn-quiet mt-5">Open the booking sheet</button>
                        </article>

                        <div class="panel relative overflow-x-auto" tabindex="0" role="region" aria-label="Example orders">
                            <table class="w-full min-w-[45rem]">
                                <thead class="text-ink-soft"><tr class="border-b border-line">
                                    @foreach (['Order', 'Guest', 'Waiting', 'Status', 'Total', ''] as $heading)
                                        <th scope="col" class="px-3.5 py-3.5 font-semibold {{ $heading === 'Total' ? 'text-end' : 'text-start' }}">{!! $heading ?: '<span class="sr-only">Actions</span>' !!}</th>
                                    @endforeach
                                </tr></thead>
                                <tbody>
                                    <tr class="hover:bg-sunken">
                                        <td class="px-3.5 py-4"><span class="font-display text-lg font-bold tabular-nums">1042</span><span class="flex items-center gap-1.5 text-sm text-ink-soft"><x-icon name="bike" class="size-4" />Delivery</span></td>
                                        <td class="px-3.5 py-4"><span class="block whitespace-nowrap font-semibold">Hina Qureshi</span><span class="whitespace-nowrap text-sm text-ink-soft">3 dishes, no onion</span></td>
                                        <td class="px-3.5 py-4"><span class="font-semibold tabular-nums">12 min</span><span class="mt-1.5 block h-1.5 w-24 overflow-hidden rounded-full bg-line"><span class="block h-full w-3/5 rounded-full bg-accent"></span></span></td>
                                        <td class="px-3.5 py-4"><span class="chip bg-accent-soft text-on-accent-soft"><svg viewBox="0 0 12 12" aria-hidden="true">{!! $shape['half'] !!}</svg>Cooking</span></td>
                                        <td class="px-3.5 py-4 text-end font-semibold tabular-nums" dir="ltr">$38.50</td>
                                        <td class="px-3.5 py-4"><div class="flex justify-end gap-2"><button type="button" class="btn btn-primary px-4!">Mark ready</button><button type="button" class="btn btn-quiet btn-icon" aria-label="More for order 1042"><x-icon name="ellipsis" /></button></div></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <span class="chip bg-sunken text-ink"><svg viewBox="0 0 12 12" aria-hidden="true">{!! $shape['ring'] !!}</svg>New</span>
                            <span class="chip bg-accent-soft text-on-accent-soft"><svg viewBox="0 0 12 12" aria-hidden="true">{!! $shape['half'] !!}</svg>Cooking</span>
                            <span class="chip bg-primary-soft text-on-primary-soft"><x-icon name="check" />Ready</span>
                            <span class="chip bg-danger-soft text-on-danger-soft"><svg viewBox="0 0 12 12" aria-hidden="true">{!! $shape['late'] !!}</svg>Late</span>
                        </div>
                    </div>
                </div>
            </section>

            <section aria-labelledby="dish-title">
                <h2 id="dish-title" class="sg-title">Menu card</h2>
                <p class="mt-2 max-w-2xl text-ink-soft">For restaurant websites. The plate rests on the card, and the tear line separates the dish from the order.</p>
                <article class="dish mt-16">
                    <div class="p-6 pb-5">
                        <h3 class="text-2xl font-bold">Charcoal lime chicken</h3>
                        <p class="mt-2 text-ink-soft">Half a chicken off the coals, green chilli butter, charred lime and warm flatbread.</p>
                        <p class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm font-semibold">
                            <span class="flex items-center gap-1.5"><x-icon name="leaf" class="size-4 text-primary" />Halal</span>
                            <span class="flex items-center gap-1 text-danger" role="img" aria-label="Spice level 2 of 3"><x-icon name="flame" class="size-4" /><x-icon name="flame" class="size-4" /><x-icon name="flame" class="size-4 opacity-30" /></span>
                        </p>
                        <fieldset class="mt-5">
                            <legend class="sr-only">Size</legend>
                            <div class="flex flex-wrap gap-2">
                                <label class="size"><input type="radio" name="size" value="1650" checked><span>For one</span></label>
                                <label class="size"><input type="radio" name="size" value="2900"><span>To share</span></label>
                            </div>
                        </fieldset>
                    </div>
                    <svg class="dish-plate" viewBox="0 0 200 200" aria-hidden="true">
                        <circle cx="100" cy="100" r="96" fill="#fbfdfa" /><circle cx="100" cy="100" r="96" fill="none" stroke="#dbe4da" stroke-width="3" /><circle cx="100" cy="100" r="72" fill="#eef3ec" />
                        <path d="M44 118c-6-40 26-66 62-60 34 4 54 30 48 58-4 24-26 34-54 34-30 0-52-8-56-32Z" fill="#b9651a" />
                        <path d="M54 112c-2-30 22-50 52-46 28 4 42 22 38 44-4 18-22 26-44 26-26 0-44-6-46-24Z" fill="#d98425" />
                        <path d="M70 84l44 44M88 76l42 42M62 104l30 30" stroke="#74401a" stroke-width="6" stroke-linecap="round" />
                        <circle cx="146" cy="140" r="22" fill="#7fbb3f" /><circle cx="146" cy="140" r="16" fill="#e4f0b4" /><path d="M146 124v32M130 140h32M135 129l22 22M157 129l-22 22" stroke="#a9c95a" stroke-width="2.5" />
                        <path d="M58 62c10-14 26-14 34-4-8 12-22 14-34 4ZM118 52c4-12 18-18 28-12-2 12-14 20-28 12Z" fill="#2d7f58" />
                        <circle cx="76" cy="152" r="5" fill="#a5244f" /><circle cx="96" cy="160" r="4" fill="#a5244f" /><circle cx="60" cy="140" r="3.5" fill="#a5244f" />
                    </svg>
                    <div class="dish-foot">
                        <span class="font-display text-3xl font-extrabold tabular-nums" data-total dir="ltr">$16.50</span>
                        <div class="flex items-center gap-2">
                            <button type="button" class="btn btn-quiet btn-icon" data-step="-1" aria-label="One less"><x-icon name="minus" /></button>
                            <output class="w-8 text-center text-lg font-bold tabular-nums" aria-label="Quantity">1</output>
                            <button type="button" class="btn btn-quiet btn-icon" data-step="1" aria-label="One more"><x-icon name="plus" /></button>
                            <button type="button" class="btn btn-primary"><x-icon name="shopping-bag" />Add</button>
                        </div>
                    </div>
                </article>
            </section>

            <section aria-labelledby="button-title">
                <h2 id="button-title" class="sg-title">Buttons</h2>
                <div class="panel relative mt-6 overflow-x-auto p-6" tabindex="0" role="region" aria-label="Button states">
                    <table class="min-w-[40rem]">
                        <thead><tr class="text-ink-soft"><th scope="col" class="pe-6 text-start font-semibold">Kind</th>@foreach (['Default', 'Focused', 'Unavailable', 'Working'] as $state)<th scope="col" class="pe-6 pb-3 text-start font-semibold">{{ $state }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ([['btn-primary', 'Accept order', 'Main action'], ['btn-quiet', 'Print ticket', 'Other actions'], ['btn-danger', 'Cancel order', 'Cannot be undone']] as [$class, $label, $use])
                                <tr>
                                    <th scope="row" class="py-2.5 pe-8 text-start font-semibold">{{ $use }}</th>
                                    <td class="py-2.5 pe-6"><button type="button" class="btn {{ $class }}">{{ $label }}</button></td>
                                    <td class="py-2.5 pe-6"><button type="button" class="btn {{ $class }} show-focus">{{ $label }}</button></td>
                                    <td class="py-2.5 pe-6"><button type="button" class="btn {{ $class }}" disabled>{{ $label }}</button></td>
                                    <td class="py-2.5 pe-6"><button type="button" class="btn {{ $class }}" aria-busy="true"><x-icon name="loader-circle" class="spin size-5" />{{ $label }}</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section aria-labelledby="form-title">
                <h2 id="form-title" class="sg-title">Form</h2>
                <form class="panel mt-6 grid max-w-2xl gap-6 p-6 sm:grid-cols-2 sm:p-8" onsubmit="return false" novalidate>
                    <div class="sm:col-span-2">
                        <label for="p-name" class="mb-1.5 block font-semibold">Dish name</label>
                        <input id="p-name" class="input" value="Charcoal lime chicken">
                    </div>
                    <div>
                        <label for="p-price" class="mb-1.5 block font-semibold">Price</label>
                        <div class="relative"><span class="pointer-events-none absolute inset-y-0 start-0 grid w-11 place-items-center text-ink-soft" aria-hidden="true">$</span>
                            <input id="p-price" class="input ps-11! tabular-nums" value="16.5o" inputmode="decimal" aria-invalid="true" aria-describedby="p-price-error" dir="ltr"></div>
                        <p id="p-price-error" class="mt-1.5 flex items-center gap-1.5 font-medium text-danger"><x-icon name="circle-alert" class="size-4 shrink-0" />Use numbers only, such as 16.50</p>
                    </div>
                    <div>
                        <label for="p-category" class="mb-1.5 block font-semibold">Category</label>
                        <div class="relative"><select id="p-category" class="input"><option>From the coals</option><option>Small plates</option><option>Desserts</option></select><x-icon name="chevron-down" class="pointer-events-none absolute end-3.5 top-3.5 size-5 text-ink-soft" /></div>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="p-text" class="mb-1.5 block font-semibold">Description <span class="font-normal text-ink-soft">(optional)</span></label>
                        <textarea id="p-text" class="input" rows="3" placeholder="What makes it good?" aria-describedby="p-text-hint"></textarea>
                        <p id="p-text-hint" class="mt-1.5 text-ink-soft">One or two sentences read best on a phone.</p>
                    </div>
                    <label class="flex items-center gap-3 font-semibold sm:col-span-2"><input type="checkbox" role="switch" class="toggle" checked>On the menu today</label>
                    <div class="flex flex-wrap gap-3 sm:col-span-2"><button type="submit" class="btn btn-primary">Save dish</button><button type="button" class="btn btn-quiet">Discard changes</button></div>
                </form>
            </section>

            <section aria-labelledby="type-title">
                <h2 id="type-title" class="sg-title">Type</h2>
                <p class="mt-2 max-w-2xl text-ink-soft">Bricolage Grotesque for headings and figures, Figtree for everything else. Vazirmatn and Noto Nastaliq Urdu are proposed for Arabic and Urdu.</p>
                <dl class="panel mt-6 divide-y divide-line px-6">
                    @foreach ([
                        ['Display', '56 / 1.05, 800', 'font-display text-[2.5rem] sm:text-[3.5rem] font-extrabold leading-[1.05] tracking-tight', 'Open for dinner'],
                        ['Title 1', '36 / 1.12, 800', 'font-display text-4xl font-extrabold leading-[1.12] tracking-tight', 'Tonight at Saffron Table'],
                        ['Title 2', '26 / 1.2, 700', 'font-display text-[1.625rem] font-bold leading-tight tracking-tight', 'From the coals'],
                        ['Title 3', '20 / 1.3, 700', 'font-display text-xl font-bold leading-snug', 'Next bookings'],
                        ['Figures', '40 / 1, 800, tabular', 'font-display text-[2.5rem] font-extrabold leading-none tabular-nums', '$1,284.50'],
                        ['Lead', '18 / 1.55', 'text-lg', 'Half a chicken off the coals, green chilli butter and charred lime.'],
                        ['Body', '16 / 1.55', 'text-base', 'Orders placed after 22:30 are cooked when the kitchen opens tomorrow.'],
                        ['Small', '14 / 1.5', 'text-sm text-ink-soft', 'Last changed by Amira at 18:04'],
                    ] as [$name, $spec, $class, $sample])
                        <div class="grid items-baseline gap-x-6 gap-y-1 py-5 sm:grid-cols-[11rem_minmax(0,1fr)]">
                            <dt><span class="block font-semibold">{{ $name }}</span><span class="text-sm text-ink-soft" dir="ltr">{{ $spec }}</span></dt>
                            <dd class="{{ $class }}">{{ $sample }}</dd>
                        </div>
                    @endforeach
                    <div class="grid items-baseline gap-x-6 py-5 sm:grid-cols-[11rem_minmax(0,1fr)]"><dt class="font-semibold">Arabic</dt><dd lang="ar" dir="rtl" class="arabic text-[1.625rem] font-bold">قائمة الطعام جاهزة للطلب الآن</dd></div>
                    <div class="grid items-baseline gap-x-6 py-5 sm:grid-cols-[11rem_minmax(0,1fr)]"><dt class="font-semibold">Urdu</dt><dd lang="ur" dir="rtl" class="urdu text-[1.625rem]">آج رات کا مینو آرڈر کے لیے تیار ہے</dd></div>
                </dl>
            </section>

            <section aria-labelledby="colour-title">
                <h2 id="colour-title" class="sg-title">Colour</h2>
                <div class="mt-6 grid gap-6 lg:grid-cols-3">
                    @foreach ($tokens->scales() as $name => $steps)
                        <div>
                            <h3 class="font-bold capitalize">{{ $name }}</h3>
                            <div class="mt-2 flex h-16 overflow-hidden rounded-2xl border border-line" dir="ltr">@foreach ($steps as $hex)<span class="grow" style="background: {{ $hex }}"></span>@endforeach</div>
                            <p class="mt-1.5 text-sm text-ink-soft" dir="ltr">{{ implode('  ', array_keys($steps)) }}</p>
                        </div>
                    @endforeach
                </div>
                <div class="mt-10 grid gap-6 lg:grid-cols-2">
                    @foreach (['Light' => $tokens->light, 'Dark' => $tokens->dark] as $theme => $colours)
                        <div class="rounded-[1.5rem] border p-6" style="background: {{ $colours['paper'] }}; color: {{ $colours['ink'] }}; border-color: {{ $colours['line'] }}">
                            <h3 class="text-xl font-bold">{{ $theme }}</h3>
                            @foreach ($semantic as $group => $names)
                                <h4 class="mt-5 font-semibold">{{ $group }}</h4>
                                <ul class="mt-2 grid grid-cols-2 gap-x-4 gap-y-2 sm:grid-cols-3">
                                    @foreach ($names as $name)
                                        <li class="flex min-w-0 items-center gap-2.5"><span class="size-10 shrink-0 rounded-xl border" style="background: {{ $colours[$name] }}; border-color: {{ $colours['line-strong'] }}"></span><span class="min-w-0 text-sm leading-tight"><span class="block break-words font-medium">{{ $name }}</span><span style="color: {{ $colours['ink-soft'] }}" dir="ltr">{{ $colours[$name] }}</span></span></li>
                                    @endforeach
                                </ul>
                            @endforeach
                            <h4 class="mt-6 font-semibold">Contrast, measured from the tokens</h4>
                            <ul class="mt-2 grid gap-2 sm:grid-cols-2">
                                @foreach (DesignTokens::TEXT_PAIRS as [$front, $back])
                                    <li class="flex items-center justify-between gap-2 rounded-lg px-3 py-1.5 text-sm" style="background: {{ $colours[$back] }}; color: {{ $colours[$front] }}"><span>{{ $front }} on {{ $back }}</span><b class="tabular-nums" dir="ltr">{{ number_format(Contrast::ratio($colours[$front], $colours[$back]), 1) }}</b></li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
                <p class="mt-4 text-ink-soft">Text needs 4.5 and borders need 3. A test fails the build if any pair drops below.</p>
            </section>
        </div>
    </main>
</body>
</html>
