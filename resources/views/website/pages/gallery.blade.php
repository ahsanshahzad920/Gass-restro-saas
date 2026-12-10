@extends($theme->view('layouts.app'))

@section('content')
    @include('website.partials.page-header', ['title' => $pageTitle])
    <div class="ws-container ws-section pt-0" x-data="{ open: null }">
        @if ($images->isEmpty())
            <p class="opacity-75">{{ __('Photos are coming soon.') }}</p>
        @else
            <ul class="grid grid-cols-2 gap-3 md:grid-cols-3 lg:grid-cols-4">
                @foreach ($images as $image)
                    <li>
                        <button type="button" class="block w-full overflow-hidden rounded-xl" @click="open = @js(['src' => $image->image(), 'alt' => (string) $image->caption])" aria-label="{{ $image->caption ?: __('Open photo :n', ['n' => $loop->iteration]) }}">
                            @include('website.partials.img', ['src' => $image->image('thumb'), 'alt' => (string) $image->caption, 'class' => 'aspect-square w-full object-cover transition hover:scale-105', 'w' => 480, 'h' => 480])
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="mt-8">{{ $images->links() }}</div>
            <div x-show="open" x-cloak class="fixed inset-0 z-50 grid place-items-center bg-black/85 p-4" role="dialog" aria-modal="true" aria-label="{{ __('Photo') }}" @keydown.escape.window="open = null" @click.self="open = null">
                {{-- x-if, not just :src: the <img> must not exist until a photo is opened, or an empty
                     src would make the browser fetch the page URL and log a broken image. --}}
                <template x-if="open">
                    <figure class="max-w-4xl">
                        <button type="button" class="mb-2 ms-auto grid size-10 place-items-center rounded-full bg-white text-black" @click="open = null" aria-label="{{ __('Close') }}"><x-ui.icon name="x" class="size-5" /></button>
                        <img :src="open.src" :alt="open.alt" class="max-h-[80vh] rounded-xl">
                        <figcaption class="mt-2 text-center text-white" x-text="open.alt"></figcaption>
                    </figure>
                </template>
            </div>
        @endif
    </div>
@endsection
