@props(['text', 'id'])
<span class="tip-host">{{ $slot }}<span class="tip" role="tooltip" id="{{ $id }}">{{ $text }}</span></span>
