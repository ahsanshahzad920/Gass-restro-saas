@php($posts = \App\Models\SitePost::query()->published()->with(['media', 'category'])->limit(3)->get())
@if ($posts->isNotEmpty())
    <section class="hx-section ws-reveal" aria-labelledby="blog-title">
        <div class="hx-container">
            <div class="flex flex-wrap items-end justify-between gap-4">
                @include('theme-heritage::partials.title', ['id' => 'blog-title', 'kicker' => __('Stories'), 'text' => $website->heading('blog', __('Read Our Blog Post'), 'heading', $site), 'center' => false])
                <a href="{{ route('tenant.site.blog') }}" class="hx-btn hx-btn-outline hx-btn-sm">{{ __('Show All') }}</a>
            </div>
            <div class="hx-blog-grid">
                @foreach ($posts as $post)
                    @php($minutes = max(1, (int) ceil(str_word_count(strip_tags((string) $post->body.' '.$post->excerpt)) / 200)))
                    <article class="hx-post">
                        @include('website.partials.img', ['src' => $post->image(), 'alt' => '', 'class' => 'hx-post-img', 'w' => 640, 'h' => 400])
                        <p class="hx-kicker"><time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->isoFormat('LL') }}</time> · {{ trans_choice(':n min read|:n min read', $minutes, ['n' => $minutes]) }}</p>
                        <h3 class="hx-post-title"><a href="{{ route('tenant.site.post', $post->slug) }}">{{ $post->title }}</a></h3>
                        @if ($post->excerpt)<p class="hx-post-excerpt">{{ $post->excerpt }}</p>@endif
                        <a href="{{ route('tenant.site.post', $post->slug) }}" class="hx-link mt-auto" aria-label="{{ __('Read more: :title', ['title' => $post->title]) }}">{{ __('Read more') }} →</a>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
@endif
