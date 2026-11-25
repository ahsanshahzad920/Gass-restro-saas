@props(['items'])
<nav aria-label="{{ __('Breadcrumb') }}" {{ $attributes }}><ol class="flex flex-wrap items-center gap-x-2 text-ink-soft">
    @foreach ($items as $text => $url)<li class="flex items-center gap-2">@unless ($loop->first)<span aria-hidden="true">/</span>@endunless @if ($url)<a class="font-semibold hover:text-ink hover:underline" href="{{ $url }}">{{ $text }}</a>@else<span aria-current="page" class="text-ink">{{ $text }}</span>@endif</li>@endforeach
</ol></nav>
