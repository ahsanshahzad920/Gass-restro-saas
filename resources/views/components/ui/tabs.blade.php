@props(['id', 'label', 'tabs'])
<div {{ $attributes }}>
    <div class="switcher" role="tablist" aria-label="{{ $label }}">
        @foreach ($tabs as $key => $text)<button type="button" role="tab" id="{{ $id }}-{{ $key }}" aria-controls="{{ $id }}-{{ $key }}-panel" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? 0 : -1 }}">{{ $text }}</button>@endforeach
    </div>
    @foreach ($tabs as $key => $text)<div role="tabpanel" id="{{ $id }}-{{ $key }}-panel" aria-labelledby="{{ $id }}-{{ $key }}" tabindex="0" class="mt-4 rounded-lg" @unless ($loop->first) hidden @endunless>{{ ${$key} ?? '' }}</div>@endforeach
</div>
