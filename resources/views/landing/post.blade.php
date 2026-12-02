@php
    $jsonLd = [['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => $post->title, 'datePublished' => $post->published_at?->toIso8601String(), 'dateModified' => $post->updated_at?->toIso8601String(), 'url' => url()->current()]];
@endphp
<x-landing.layout :title="$post->title" :description="$post->seo['description'] ?? $post->excerpt" :settings="$settings" :pages="$pages" :footer="$sections->get('footer')" :json-ld="$jsonLd">
    <article class="lp-section">
        <div class="lp-container max-w-3xl">
            <a href="{{ route('blog') }}" class="font-semibold text-tomato-700">← {{ __('Blog') }}</a>
            <h1 class="mt-4 text-4xl font-extrabold leading-tight sm:text-5xl">{{ $post->title }}</h1>
            <p class="mt-3 text-ink-soft"><time datetime="{{ $post->published_at?->toDateString() }}">{{ $post->published_at?->toFormattedDateString() }}</time></p>
            @php($cover = $post->getFirstMediaUrl('cover'))
            @if ($cover)<img src="{{ $cover }}" alt="" class="mt-8 aspect-[16/9] w-full rounded-2xl object-cover">@endif
            <div class="lp-prose mt-8 text-lg">{!! \Illuminate\Support\Str::markdown((string) $post->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
        </div>
    </article>
</x-landing.layout>
