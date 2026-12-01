@extends($theme->view('layouts.app'))

@section('content')
    @include('website.partials.page-header', ['title' => $category?->name ?? $pageTitle])
    <div class="ws-container ws-section pt-0">
        @if ($categories->isNotEmpty())
            <nav class="mb-8 flex flex-wrap gap-2" aria-label="{{ __('Blog categories') }}">
                <a href="{{ route('tenant.site.blog') }}" @class(['ws-btn min-h-10 px-4', 'ws-btn-solid' => $category === null, 'ws-btn-outline' => $category !== null]) @if ($category === null) aria-current="page" @endif>{{ __('All') }}</a>
                @foreach ($categories as $c)
                    <a href="{{ route('tenant.site.blog', ['category' => $c->slug]) }}" @class(['ws-btn min-h-10 px-4', 'ws-btn-solid' => $category?->id === $c->id, 'ws-btn-outline' => $category?->id !== $c->id]) @if ($category?->id === $c->id) aria-current="page" @endif>{{ $c->name }}</a>
                @endforeach
            </nav>
        @endif
        @if ($posts->isEmpty())
            <p class="opacity-75">{{ __('No posts yet.') }}</p>
        @else
            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)@include('website.partials.post-card', ['post' => $post])@endforeach
            </div>
            <div class="mt-8">{{ $posts->links() }}</div>
        @endif
    </div>
@endsection
