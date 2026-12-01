<article class="ws-card flex h-full flex-col">
    @include('website.partials.img', ['src' => $post->image(), 'alt' => '', 'class' => 'ws-img'])
    <div class="flex flex-1 flex-col gap-2 p-5">
        <p class="text-sm opacity-75"><time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->isoFormat('LL') }}</time>@if ($post->category) · {{ $post->category->name }}@endif</p>
        <h3 class="text-xl font-bold leading-snug"><a href="{{ route('tenant.site.post', $post->slug) }}" class="hover:underline">{{ $post->title }}</a></h3>
        @if ($post->excerpt)<p class="line-clamp-3 opacity-85">{{ $post->excerpt }}</p>@endif
        <a href="{{ route('tenant.site.post', $post->slug) }}" class="mt-auto pt-2 font-semibold text-[var(--color-primary-ink)]" aria-label="{{ __('Read more: :title', ['title' => $post->title]) }}">{{ __('Read more') }} →</a>
    </div>
</article>
