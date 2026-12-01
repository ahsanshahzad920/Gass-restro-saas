{{-- A custom page from the simple page builder: rich text blocks, images, call-to-action and FAQ blocks. --}}
@extends($theme->view('layouts.app'))

@section('content')
    @include('website.partials.page-header', ['title' => $page->title])
    <div class="ws-container ws-section grid gap-10 pt-0">
        @if (filled($page->body))
            <div class="ws-prose">{!! \App\Support\Website\Html::clean((string) $page->body) !!}</div>
        @endif
        @foreach ((array) ($page->blocks ?? []) as $block)
            @php($data = (array) ($block['data'] ?? []))
            @php($locale = app()->getLocale())
            @switch($block['type'] ?? '')
                @case('text')
                    <div class="ws-prose">{!! \App\Support\Website\Html::clean((string) ($data['content'][$locale] ?? reset($data['content']) ?: '')) !!}</div>
                    @break
                @case('image')
                    @if ($src = $data['url'] ?? null)
                        <figure>@include('website.partials.img', ['src' => \Illuminate\Support\Facades\Storage::disk('public')->url($src), 'alt' => (string) ($data['alt'] ?? ''), 'class' => 'w-full rounded-[var(--ws-radius)] object-cover', 'w' => 1200, 'h' => 700])
                            @if ($data['alt'] ?? null)<figcaption class="mt-2 text-sm opacity-75">{{ $data['alt'] }}</figcaption>@endif</figure>
                    @endif
                    @break
                @case('cta')
                    <div class="ws-newsletter-box flex flex-wrap items-center justify-between gap-4 rounded-[var(--ws-radius)] p-8">
                        <p class="ws-h text-2xl font-bold">{{ $data['heading'][$locale] ?? reset($data['heading']) ?: '' }}</p>
                        @if (str_starts_with((string) ($data['url'] ?? ''), 'https://') || str_starts_with((string) ($data['url'] ?? ''), '/'))
                            <a href="{{ $data['url'] }}" class="ws-btn ws-btn-solid">{{ $data['label'][$locale] ?? reset($data['label']) ?: __('Learn more') }}</a>
                        @endif
                    </div>
                    @break
            @endswitch
        @endforeach
    </div>
@endsection
