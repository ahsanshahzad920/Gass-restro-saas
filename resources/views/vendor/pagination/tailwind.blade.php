@if ($paginator->hasPages())
    <nav aria-label="{{ __('Pages') }}" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-ink-soft">{{ __('Showing :from to :to of :total', ['from' => $paginator->firstItem() ?? 0, 'to' => $paginator->lastItem() ?? 0, 'total' => $paginator->total()]) }}</p>
        <div class="flex flex-wrap gap-2">
            @if ($paginator->onFirstPage())<span class="btn btn-quiet btn-small" aria-disabled="true">{{ __('Previous') }}</span>@else<a class="btn btn-quiet btn-small" rel="prev" href="{{ $paginator->previousPageUrl() }}">{{ __('Previous') }}</a>@endif
            @foreach ($elements as $element)
                @if (is_string($element))<span class="grid min-w-9 place-items-center text-ink-soft" aria-hidden="true">{{ $element }}</span>@endif
                @if (is_array($element))@foreach ($element as $page => $url)<a class="btn btn-small tabular-nums {{ $page === $paginator->currentPage() ? 'btn-primary' : 'btn-quiet' }}" href="{{ $url }}" aria-label="{{ __('Page :n', ['n' => $page]) }}" @if ($page === $paginator->currentPage()) aria-current="page" @endif>{{ $page }}</a>@endforeach @endif
            @endforeach
            @if ($paginator->hasMorePages())<a class="btn btn-quiet btn-small" rel="next" href="{{ $paginator->nextPageUrl() }}">{{ __('Next') }}</a>@else<span class="btn btn-quiet btn-small" aria-disabled="true">{{ __('Next') }}</span>@endif
        </div>
    </nav>
@endif
