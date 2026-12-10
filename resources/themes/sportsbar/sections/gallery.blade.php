{{-- The photo wall: the restaurant's own gallery (Website → Gallery) in a masonry grid, each photo
     opening in a lightbox. Nothing uploaded means no section. --}}
@php
    $photos = \App\Models\GalleryImage::query()->where('is_visible', true)->orderBy('sort')->with('media')->limit(12)->get();
@endphp
@if ($photos->isNotEmpty())
    <section class="ws-section ws-reveal" aria-labelledby="gallery-title" id="gallery" x-data="{ open: null }">
        <div class="ws-container">
            @include('website.partials.heading', [
                'key' => 'gallery',
                'eyebrow' => __('The room'),
                'title' => __('Inside the bar'),
            ])
            <ul class="ws-sb-masonry">
                @foreach ($photos as $photo)
                    <li>
                        <button type="button" class="block w-full overflow-hidden rounded-[var(--ws-radius-md)]"
                                @click="open = @js(['src' => $photo->image(), 'alt' => (string) $photo->caption])"
                                aria-label="{{ $photo->caption ?: __('Open photo :n', ['n' => $loop->iteration]) }}">
                            @include('website.partials.img', ['src' => $photo->image('thumb'), 'alt' => (string) $photo->caption, 'class' => 'w-full transition hover:scale-[1.03]', 'w' => 480, 'h' => 480])
                        </button>
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('tenant.site.gallery') }}" class="ws-btn ws-btn-outline mt-8">{{ __('See every photo') }}</a>

            <div x-show="open" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-black/90 p-4" role="dialog" aria-modal="true"
                 aria-label="{{ __('Photo') }}" @keydown.escape.window="open = null" @click.self="open = null">
                {{-- x-if, not just :src: the <img> must not exist until a photo is opened, or an empty
                     src would make the browser fetch the page URL and log a broken image. --}}
                <template x-if="open">
                    <figure class="max-w-4xl">
                        <button type="button" class="ws-icon-btn mb-2 ms-auto" @click="open = null" aria-label="{{ __('Close') }}"><x-ui.icon name="x" class="size-5" /></button>
                        <img :src="open.src" :alt="open.alt" class="max-h-[80vh] rounded-[var(--ws-radius-md)]">
                        <figcaption class="mt-2 text-center text-white" x-text="open.alt"></figcaption>
                    </figure>
                </template>
            </div>
        </div>
    </section>
@endif
