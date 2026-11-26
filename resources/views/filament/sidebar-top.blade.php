<div>
    @if ($gauge)<x-nav.gauge :percent="$gauge['percent']" :value="$gauge['value']" :label="$gauge['label']" />@endif
    <button type="button" data-palette-open class="btn btn-quiet mt-4 w-full justify-start! px-4! font-medium! whitespace-nowrap text-ink-soft!"><x-ui.icon name="search" class="size-4" />{{ __('Find or go to') }}<kbd class="ms-auto whitespace-nowrap rounded-md border border-line bg-sunken px-1.5 text-xs" dir="ltr">Ctrl K</kbd></button>
</div>
