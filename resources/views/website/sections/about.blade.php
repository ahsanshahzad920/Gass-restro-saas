@php($aboutImage = \App\Models\GalleryImage::query()->where('is_visible', true)->orderBy('sort')->first()?->image())
<section class="ws-section ws-about" aria-labelledby="about-title">
    <div class="ws-container grid items-center gap-10 md:grid-cols-2">
        <div class="relative">
            @include('website.partials.img', ['src' => $aboutImage, 'alt' => '', 'class' => 'ws-about-img aspect-[4/3] w-full object-cover'])
            @if ($years = $website->setting('years', $site))
                <p class="ws-years absolute -bottom-5 end-5 grid place-items-center rounded-full bg-[var(--color-primary)] p-5 text-center text-[var(--color-on-primary)] shadow-lg"><strong class="ws-h text-4xl">{{ $years }}+</strong><span class="text-xs font-semibold uppercase">{{ __('years of taste') }}</span></p>
            @endif
        </div>
        <div>
            <p class="ws-eyebrow">{{ $website->heading('about', __('About us'), 'subheading', $site) }}</p>
            <h2 id="about-title" class="ws-title mt-1">{{ $website->heading('about', $site->tagline ?: __('Cooked with care, served with love'), 'heading', $site) }}</h2>
            <div class="ws-prose mt-5 opacity-90">{!! nl2br(e((string) $site->about)) !!}</div>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="{{ route('tenant.site.about') }}" class="ws-btn ws-btn-solid">{{ __('Read our story') }}</a>
                @if ($video = $website->setting('video_url', $site))
                    <div x-data="{ open: false }">
                        <button type="button" class="ws-btn ws-btn-outline" @click="open = true"><x-ui.icon name="play" class="size-4" />{{ __('Watch video') }}</button>
                        <div x-show="open" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-black/80 p-4" role="dialog" aria-modal="true" aria-label="{{ __('Video') }}" @keydown.escape.window="open = false" @click.self="open = false">
                            <div class="w-full max-w-3xl">
                                <button type="button" class="ms-auto mb-2 grid size-10 place-items-center rounded-full bg-white text-black" @click="open = false" aria-label="{{ __('Close') }}"><x-ui.icon name="x" class="size-5" /></button>
                                <template x-if="open"><iframe src="{{ $video }}" class="aspect-video w-full rounded-xl" allow="autoplay; encrypted-media" allowfullscreen title="{{ __('Video') }}"></iframe></template>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</section>
