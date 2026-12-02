<x-landing.layout :title="__('Blog')" :settings="$settings" :pages="$pages" :footer="$sections->get('footer')">
    <section class="lp-section" aria-labelledby="blog-title">
        <div class="lp-container">
            <h1 id="blog-title" class="lp-h2">{{ __('Blog') }}</h1>
            @if ($posts->isEmpty())
                <p class="lp-lead mt-6">{{ __('No articles yet.') }}</p>
            @else
                <ul class="mt-10 grid gap-5 md:grid-cols-3">
                    @foreach ($posts as $post)@include('landing.partials.post-card', ['post' => $post])@endforeach
                </ul>
                <div class="mt-10">{{ $posts->links() }}</div>
            @endif
        </div>
    </section>
</x-landing.layout>
