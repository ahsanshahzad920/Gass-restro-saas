<x-landing.layout :title="$page->title" :settings="$settings" :pages="$pages" :footer="$sections->get('footer')">
    <article class="lp-section">
        <div class="lp-container max-w-3xl">
            <h1 class="text-4xl font-extrabold leading-tight">{{ $page->title }}</h1>
            <div class="lp-prose mt-8">{!! \Illuminate\Support\Str::markdown((string) $page->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
        </div>
    </article>
</x-landing.layout>
