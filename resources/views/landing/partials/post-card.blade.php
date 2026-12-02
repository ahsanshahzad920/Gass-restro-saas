<li>
    <article class="lp-card relative flex h-full flex-col overflow-hidden">
        @php($cover = $post->getFirstMediaUrl('cover'))
        @if ($cover)<img src="{{ $cover }}" alt="" class="aspect-[16/9] w-full object-cover" loading="lazy">@endif
        <div class="flex grow flex-col p-6">
            <p class="text-sm text-ink-soft"><time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->toFormattedDateString() }}</time> · {{ __(':n min read', ['n' => max(1, (int) ceil(str_word_count(strip_tags((string) $post->body)) / 220))]) }}</p>
            <h3 class="mt-2 text-xl font-bold"><a href="{{ route('blog.post', $post->slug) }}" class="after:absolute after:inset-0 hover:text-tomato-700">{{ $post->title }}</a></h3>
            @if ($post->excerpt)<p class="mt-2 text-ink-soft">{{ $post->excerpt }}</p>@endif
        </div>
    </article>
</li>
