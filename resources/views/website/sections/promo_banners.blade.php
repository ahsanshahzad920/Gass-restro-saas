@php($promos = \App\Models\SiteBlock::query()->shown('promo')->with('media')->limit(2)->get()->reject(fn ($p) => $p->ends_at?->isPast()))
@if ($promos->isNotEmpty())
    <section class="ws-section ws-promos" aria-label="{{ __('Offers') }}">
        <div class="ws-container grid gap-6 md:grid-cols-2">
            @foreach ($promos as $i => $promo)
                <article @class(['ws-promo relative isolate overflow-hidden p-8 sm:p-10', $i === 0 ? 'ws-promo-a' : 'ws-promo-b'])>
                    @include('website.partials.img', ['src' => $promo->image(), 'alt' => '', 'class' => 'absolute inset-0 -z-10 h-full w-full object-cover opacity-25'])
                    @if ($badge = $promo->meta['badge'] ?? null)<p class="ws-eyebrow">{{ $badge }}</p>@endif
                    <h3 class="ws-h mt-2 text-3xl font-bold">{{ $promo->title }}</h3>
                    @if ($promo->subtitle)<p class="mt-3 max-w-sm opacity-90">{{ $promo->subtitle }}</p>@endif
                    @if ($code = $promo->meta['coupon'] ?? null)<p class="mt-3 text-sm">{{ __('Use code') }} <strong class="rounded border border-dashed border-current px-2 py-0.5 font-mono">{{ $code }}</strong></p>@endif
                    @if ($promo->ends_at)
                        <div x-data="wsCountdown(@js($promo->ends_at->toIso8601String()))" class="mt-5 flex gap-2 tabular-nums" role="timer" aria-label="{{ __('Offer ends :date', ['date' => $promo->ends_at->isoFormat('LLL')]) }}">
                            @foreach (['d' => __('Days'), 'h' => __('Hours'), 'm' => __('Min'), 's' => __('Sec')] as $unit => $label)
                                <span class="grid min-w-14 place-items-center rounded-lg bg-black/15 px-2 py-1.5"><strong class="text-xl" x-text="String({{ $unit }}).padStart(2, '0')">00</strong><small>{{ $label }}</small></span>
                            @endforeach
                        </div>
                    @endif
                    <a href="{{ $promo->link ?: route('tenant.site.menu') }}" class="ws-btn ws-btn-solid mt-6">{{ $promo->link_label ?: __('Order now') }}</a>
                </article>
            @endforeach
        </div>
    </section>
@endif
