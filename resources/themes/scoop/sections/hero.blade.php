{{-- Scoop hero: centred serif headline with treats floating around it in scallop, star, blob and arch
     frames (gentle float, off for reduced motion), ending in a chocolate drip. --}}
@php
    $slide = \App\Models\SiteBlock::query()->shown('hero')->with('media')->first();
    $images = \App\Models\SiteBlock::query()->shown('hero')->with('media')->get()->map->image()->filter()
        ->merge($catalog->featured(6)->map->photoUrl()->filter())->take(5)->values();
    $shapes = ['ws-shape-scallop', 'ws-shape-star', 'ws-shape-blob', 'ws-shape-arch', 'ws-shape-scallop'];
    $spots = ['start-[3%] top-[8%] w-28 lg:w-40', 'end-[4%] top-[6%] w-24 lg:w-36', 'start-[8%] bottom-[18%] w-24 lg:w-32', 'end-[9%] bottom-[16%] w-28 lg:w-40', 'start-[44%] -bottom-2 hidden w-24 xl:block'];
@endphp
<section class="ws-hero ws-scoop-dark relative isolate overflow-hidden" aria-label="{{ __('Welcome') }}">
    <div aria-hidden="true">
        @for ($i = 0; $i < 5; $i++)
            <div @class(['ws-float absolute -z-10 opacity-90', $spots[$i], 'hidden md:block' => $i > 1])>
                @include('website.partials.img', ['src' => $images[$i] ?? null, 'alt' => '', 'class' => $shapes[$i].' aspect-square w-full object-cover', 'w' => 320, 'h' => 320, 'eager' => $i < 2])
            </div>
        @endfor
    </div>
    <div class="ws-container relative grid justify-items-center py-24 text-center md:py-32">
        <p class="ws-eyebrow">{{ $slide?->body ?? tenant()->name }}</p>
        <h1 class="mt-4 max-w-3xl text-5xl font-bold leading-tight sm:text-6xl lg:text-7xl">{{ $slide?->title ?? ($site->tagline ?: tenant()->name) }}</h1>
        @if ($text = $slide?->subtitle ?? ($site->about ? \Illuminate\Support\Str::limit((string) $site->about, 140) : null))
            <p class="mt-6 max-w-xl text-lg opacity-85">{{ $text }}</p>
        @endif
        <div class="mt-9 flex flex-wrap justify-center gap-3">
            <a href="{{ $slide?->link ?: route('tenant.site.menu') }}" class="ws-btn ws-btn-solid">{{ $slide?->link_label ?: __('Discover menu') }}</a>
            @if (\App\Filament\Restaurant\RestaurantResource::moduleOn('reservations'))<a href="{{ route('tenant.site.reservations') }}" class="ws-btn ws-btn-outline">{{ __('Book a table') }}</a>@endif
        </div>
    </div>
    <svg class="ws-drip absolute inset-x-0 -bottom-px h-16 w-full" viewBox="0 0 1440 80" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 0h1440v26c-40 0-48 38-80 38s-30-30-64-30-44 46-84 46-38-40-78-40-40 24-80 24-46-34-88-34-40 30-80 30-42-20-80-20-50 40-92 40-38-36-76-36-44 22-84 22-42-30-82-30-40 44-86 44-38-32-74-32-48 18-88 18-38-26-74-26-38 30-76 30-42-36-80-36-44 10-74 10V0z" />
    </svg>
</section>
