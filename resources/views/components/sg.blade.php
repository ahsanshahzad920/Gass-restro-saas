@props(['id', 'title', 'note' => null])
<section class="sg-section" aria-labelledby="{{ $id }}" data-shot="{{ $id }}"><h2 id="{{ $id }}" class="sg-title">{{ $title }}</h2>@if ($note)<p class="mt-2 max-w-2xl text-ink-soft">{{ $note }}</p>@endif<div class="mt-6">{{ $slot }}</div></section>
