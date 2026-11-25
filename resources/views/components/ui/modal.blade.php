@props(['id', 'title', 'drawer' => false, 'dismissable' => true])
<dialog id="{{ $id }}" aria-labelledby="{{ $id }}-title" @if ($dismissable) data-dismissable @endif {{ $attributes->class(['dialog', 'dialog-drawer' => $drawer]) }}>
    <div class="flex items-start justify-between gap-4 p-6 pb-0">
        <h2 id="{{ $id }}-title" class="text-2xl font-bold">{{ $title }}</h2>
        <x-ui.button variant="bare" icon="x" :label="__('Close')" data-dialog-close class="-me-2 -mt-2" />
    </div>
    <div class="p-6">{{ $slot }}</div>
    @isset($actions)<div class="flex flex-wrap justify-end gap-3 border-t border-line px-6 py-4">{{ $actions }}</div>@endisset
</dialog>
