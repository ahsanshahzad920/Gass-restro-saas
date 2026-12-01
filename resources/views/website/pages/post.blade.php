@extends($theme->view('layouts.app'))

@push('website-head')
    <script type="application/ld+json">{!! json_encode(array_filter(['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $post->title, 'datePublished' => $post->published_at?->toAtomString(), 'image' => $post->image(), 'publisher' => ['@type' => 'Organization', 'name' => tenant()->name]]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
@endpush

@section('content')
    <article>
        @include('website.partials.page-header', ['title' => $post->title, 'lead' => $post->excerpt])
        <div class="ws-container ws-section pt-0">
            <p class="mb-6 text-sm opacity-75"><time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->isoFormat('LL') }}</time>@if ($post->category) · <a href="{{ route('tenant.site.blog', ['category' => $post->category->slug]) }}" class="underline">{{ $post->category->name }}</a>@endif</p>
            @if ($post->image())
                @include('website.partials.img', ['src' => $post->image(), 'alt' => '', 'class' => 'mb-8 aspect-[2/1] w-full rounded-[var(--ws-radius)] object-cover', 'w' => 1200, 'h' => 600, 'eager' => true])
            @endif
            <div class="ws-prose">{!! \App\Support\Website\Html::clean((string) $post->body) !!}</div>
        </div>
    </article>
    @if ($related->isNotEmpty())
        <section class="ws-container ws-section pt-0" aria-labelledby="related-title">
            <h2 id="related-title" class="ws-title mb-6 text-2xl">{{ __('More from our blog') }}</h2>
            <div class="grid gap-6 md:grid-cols-3">@foreach ($related as $r)@include('website.partials.post-card', ['post' => $r])@endforeach</div>
        </section>
    @endif
@endsection
