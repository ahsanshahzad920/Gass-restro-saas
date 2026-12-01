@php($posts = \App\Models\SitePost::query()->published()->with(['media', 'category'])->limit(6)->get())
@if ($posts->isNotEmpty())
    <section class="ws-section ws-blog" aria-labelledby="blog-title" x-data="wsSlider()" @keydown="keys($event)">
        <div class="ws-container">
            @include('website.partials.heading', ['key' => 'blog', 'eyebrow' => __('From our blog'), 'title' => __('Stories from the kitchen'), 'arrows' => $posts->count() > 3])
            <div class="ws-track ws-track-3" x-ref="track">
                @foreach ($posts as $post)
                    @include('website.partials.post-card', ['post' => $post])
                @endforeach
            </div>
        </div>
    </section>
@endif
