@props(['kind' => 'text', 'rows' => 3])
<div role="status" aria-label="{{ __('Loading') }}" {{ $attributes }}>
    @if ($kind === 'table')
        <div class="panel divide-y divide-line">@for ($i = 0; $i < $rows; $i++)<div class="flex items-center gap-3 p-4 sm:gap-5"><span class="bone h-6 w-12 shrink-0"></span><span class="bone h-4 min-w-0 max-w-40 flex-1"></span><span class="bone ms-auto h-7 w-20 shrink rounded-full!"></span><span class="bone hidden h-9 w-28 sm:block"></span></div>@endfor</div>
    @elseif ($kind === 'card')
        <div class="panel p-6"><span class="bone h-6 w-2/5"></span><span class="bone mt-4 h-4 w-full"></span><span class="bone mt-2 h-4 w-4/5"></span><span class="bone mt-5 h-11 w-36"></span></div>
    @else
        <div class="grid gap-2">@for ($i = 0; $i < $rows; $i++)<span class="bone h-4" style="width: {{ 100 - $i * 14 }}%"></span>@endfor</div>
    @endif
</div>
