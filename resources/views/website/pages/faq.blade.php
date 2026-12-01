@extends($theme->view('layouts.app'))

@push('website-head')
    @if ($faqs->isNotEmpty())
        <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $faqs->map(fn ($f) => ['@type' => 'Question', 'name' => $f->title, 'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags((string) $f->body)]])->all()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    @endif
@endpush

@section('content')
    @include('website.partials.page-header', ['title' => $pageTitle])
    <div class="ws-container ws-section max-w-3xl pt-0">
        @forelse ($faqs as $faq)
            <details class="ws-card mb-3 p-5" @if ($loop->first) open @endif>
                <summary class="cursor-pointer text-lg font-bold">{{ $faq->title }}</summary>
                <div class="ws-prose mt-3">{!! nl2br(e((string) $faq->body)) !!}</div>
            </details>
        @empty
            <p class="opacity-75">{{ __('No questions yet. Ask us on the contact page.') }}</p>
        @endforelse
    </div>
@endsection
