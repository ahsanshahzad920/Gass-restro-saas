@props(['label', 'columns', 'minWidth' => '40rem'])
{{-- The scroll area is focusable, so keyboard users can reach columns off screen. --}}
<div {{ $attributes->class('panel scroll') }} tabindex="0" role="region" aria-label="{{ $label }}">
    <table class="grid-table" style="min-width: {{ $minWidth }}">
        <thead><tr>@foreach ($columns as $column)@php($column = is_array($column) ? $column : ['text' => $column])<th scope="col" class="{{ ($column['num'] ?? false) ? 'num' : '' }}">@if ($column['hidden'] ?? false)<span class="sr-only">{{ $column['text'] }}</span>@else{{ $column['text'] }}@endif</th>@endforeach</tr></thead>
        <tbody>{{ $slot }}</tbody>
    </table>
</div>
