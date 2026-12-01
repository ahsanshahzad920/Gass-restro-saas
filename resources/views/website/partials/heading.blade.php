{{-- Section heading: the restaurant's own wording when set, else the theme's. Optional slider arrows. --}}
<div @class(['mb-8 flex flex-wrap items-end justify-between gap-4', 'text-center justify-center' => $center ?? false])>
    <div @class(['max-w-2xl', 'mx-auto' => $center ?? false])>
        @if ($eyebrow ?? null)<p class="ws-eyebrow">{{ $website->heading($key, $eyebrow, 'subheading', $site) }}</p>@endif
        <h2 class="ws-title mt-1" id="{{ $key }}-title">{{ $website->heading($key, $title, 'heading', $site) }}</h2>
    </div>
    @if ($arrows ?? false)
        <div class="flex gap-2">
            <button type="button" class="ws-arrow" @click="prev()" aria-label="{{ __('Previous') }}"><x-ui.icon name="chevron-left" class="size-5" /></button>
            <button type="button" class="ws-arrow" @click="next()" aria-label="{{ __('Next') }}"><x-ui.icon name="chevron-right" class="size-5" /></button>
        </div>
    @endif
</div>
