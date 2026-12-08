{{-- Blog: "Read our blog post" + Show all, the 3 latest posts in scalloped-top cards. --}}
@php($posts = \App\Models\SitePost::query()->published()->with('media')->limit(3)->get())
@if ($posts->isNotEmpty())
    <section class="dz-section ws-reveal" aria-labelledby="blog-title">
        <div class="ws-container">
            <div class="dz-head-row">
                @include('theme-dessert::partials.title', ['id' => 'blog-title', 'kicker' => $website->heading('blog', __('From our kitchen'), 'subheading', $site), 'text' => $website->heading('blog', __('Read our blog post'), 'heading', $site), 'center' => false])
                <a href="{{ route('tenant.site.blog') }}" class="dz-btn dz-btn-cream">{{ $website->heading('blog', __('Show all'), 'button', $site) }}</a>
            </div>
            <div class="dz-blog-grid">
                @foreach ($posts as $post)
                    <article class="dz-post">
                        @include('website.partials.img', ['src' => $post->image(), 'alt' => '', 'class' => 'dz-post-img', 'w' => 640, 'h' => 420])
                        <div class="dz-post-body">
                            <p class="dz-post-date"><time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->isoFormat('LL') }}</time></p>
                            <h3 class="dz-post-title"><a href="{{ route('tenant.site.post', $post->slug) }}">{{ $post->title }}</a></h3>
                            @if ($post->excerpt)<p class="dz-post-excerpt">{{ $post->excerpt }}</p>@endif
                            <a href="{{ route('tenant.site.post', $post->slug) }}" class="dz-more" aria-label="{{ __('Read more: :title', ['title' => $post->title]) }}">{{ __('Read more') }} <span aria-hidden="true">→</span></a>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
@endif
