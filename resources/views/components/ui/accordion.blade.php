@props(['items'])
<div {{ $attributes->class('panel divide-y divide-line') }}>
    @foreach ($items as $question => $answer)
        <details class="group px-6" name="{{ $attributes->get('id', 'accordion') }}"><summary class="flex items-center justify-between gap-4 py-4 font-semibold">{{ $question }}<x-ui.icon name="plus" class="size-5 shrink-0 transition-transform group-open:rotate-45" /></summary><p class="pb-5 text-ink-soft">{{ $answer }}</p></details>
    @endforeach
</div>
