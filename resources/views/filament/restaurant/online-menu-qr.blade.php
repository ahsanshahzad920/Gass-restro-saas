@php($slug = \Illuminate\Support\Str::slug($menu->name))
<div class="grid gap-6">
    <div class="grid justify-items-center gap-3 text-center">
        <div class="rounded-2xl bg-white p-4" role="img" aria-label="{{ __('QR code for :name', ['name' => $menu->name]) }}">{!! $svg !!}</div>
        <p class="break-all text-ink-soft"><bdi dir="ltr">{{ $url }}</bdi></p>
        <div class="flex flex-wrap justify-center gap-2">
            <a class="btn btn-quiet" download="{{ $slug }}-qr.png" href="data:image/png;base64,{{ $png }}"><x-ui.icon name="download" class="size-4" />PNG</a>
            <a class="btn btn-quiet" download="{{ $slug }}-qr.svg" href="data:image/svg+xml;base64,{{ base64_encode($svg) }}"><x-ui.icon name="download" class="size-4" />SVG</a>
            <button type="button" class="btn btn-primary" x-on:click="window.print()"><x-ui.icon name="printer" class="size-4" />{{ __('Print table tent') }}</button>
        </div>
    </div>

    {{-- Table tent: folds in the middle, the same face printed twice so both sides read upright. --}}
    <div class="online-menu-tent grid gap-0 rounded-2xl border border-dashed border-line-strong">
        @foreach ([true, false] as $flipped)
            <div @class(['grid justify-items-center gap-2 p-6 text-center', 'rotate-180' => $flipped])>
                <p class="text-2xl font-extrabold">{{ tenant()->name }}</p>
                <p class="text-lg">{{ __('Scan to see the menu and order') }}</p>
                <div class="rounded-xl bg-white p-2">{!! $svg !!}</div>
                <p class="text-sm text-ink-soft">{{ $menu->name }}</p>
            </div>
        @endforeach
    </div>
    <style>
        @media print {
            body * { visibility: hidden; }
            .online-menu-tent, .online-menu-tent * { visibility: visible; }
            .online-menu-tent { position: absolute; inset: 0; border: 0; }
        }
    </style>
</div>
