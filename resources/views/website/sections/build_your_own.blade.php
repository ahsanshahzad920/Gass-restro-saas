{{-- Build your own: base → scoops → toppings → sauce, live preview and price, then the cart through the
     existing add-on system. Without JavaScript the button opens the same item on the order page. --}}
@php
    $byo = $catalog->find((int) $website->setting('byo_item_id', $site))
        ?? $catalog->items()->first(fn ($i) => str_starts_with(mb_strtolower((string) $i->getTranslation('name', 'en', false)), 'build') && $i->addonGroups->count() >= 2);
@endphp
@if ($byo)
    @php($data = $catalog->modalData($byo))
    <section class="ws-section ws-byo ws-reveal" aria-labelledby="build_your_own-title" id="build">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'build_your_own', 'eyebrow' => __('Your way'), 'title' => __('Build your own'), 'center' => true])
            <div class="ws-byo-card" x-data="wsBuilder({{ \Illuminate\Support\Js::from($data) }})">
                <div class="ws-byo-preview" aria-hidden="true">
                    <svg viewBox="0 0 200 240" class="w-full max-w-xs">
                        {{-- Alpine templates do not run inside SVG, so every layer is drawn and shown or hidden. --}}
                        <path x-show="base === 'cone'" d="M62 120 L100 232 L138 120 Z" fill="#D9A066" stroke="#B9824A" stroke-width="3" />
                        <rect x-show="base === 'waffle'" x="30" y="150" width="140" height="56" rx="14" fill="#E7B36F" stroke="#C48A44" stroke-width="3" />
                        <path x-show="base === 'cup'" d="M50 130 h100 l-12 86 h-76 z" fill="#FFFFFF" stroke="#E8C9D3" stroke-width="4" />
                        @foreach ([0, 1, 2] as $s)
                            <circle x-show="scoopColors.length > {{ $s }}" :cx="100 + ({{ $s }} - (scoopColors.length - 1) / 2) * 30" cy="{{ 112 - $s * 26 }}" r="38" :fill="scoopColors[{{ $s }}] || '#FFD6E4'" stroke="#fff" stroke-width="3" />
                        @endforeach
                        <path x-show="sauce" d="M64 96 q18 22 36 0 q18 22 36 0" fill="none" stroke="#7A3E22" stroke-width="7" stroke-linecap="round" />
                        @foreach (range(1, 20) as $n)
                            <circle x-show="toppingDots.length >= {{ $n }}" cx="{{ 64 + ($n * 37) % 72 }}" cy="{{ 50 + ($n * 23) % 60 }}" r="3.5" fill="{{ ['#FF5C8A', '#7C5CFF', '#FFC21A', '#2BB673'][$n % 4] }}" />
                        @endforeach
                    </svg>
                    <p class="mt-3 text-center text-2xl font-bold" x-text="total"></p>
                </div>
                <form class="grid gap-5" @submit.prevent="add()">
                    <template x-for="(g, gi) in item.groups" :key="g.id">
                        <fieldset class="ws-byo-step">
                            <legend><span class="ws-byo-num" x-text="gi + 1"></span> <span x-text="g.name"></span> <small x-text="g.min > 0 ? '{{ __('choose') }} ' + (g.min === g.max ? g.min : g.min + '–' + g.max) : '{{ __('up to') }} ' + g.max"></small></legend>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="o in g.options" :key="o.id">
                                    <label class="ws-chip-btn cursor-pointer" :class="picked(g, o) && 'is-active'">
                                        <input class="sr-only" :type="g.max === 1 ? 'radio' : 'checkbox'" :name="'g' + g.id" :value="o.id" :checked="picked(g, o)" @change="toggle(g, o)">
                                        <span x-text="o.name + (o.price ? ' +' + wsMoney(o.price) : '')"></span>
                                    </label>
                                </template>
                            </div>
                        </fieldset>
                    </template>
                    <p class="ws-error" x-show="error" x-text="error" role="alert"></p>
                    <a href="{{ $catalog->addUrl($byo) }}" class="ws-btn ws-btn-solid" x-show="false">{{ __('Build yours') }}</a>
                    <button type="submit" class="ws-btn ws-btn-solid" x-cloak>{{ __('Add to cart') }} · <span x-text="total"></span></button>
                </form>
            </div>
        </div>
    </section>
@endif
