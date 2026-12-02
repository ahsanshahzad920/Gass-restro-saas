{{-- Settings › "Setup needed": each missing item links to the tab where it is filled in. --}}
<div class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-[14px] border border-amber-200 bg-[#fff8eb] px-4 py-3 text-sm text-[#7a4300] dark:border-amber-900 dark:bg-[#3a2a12] dark:text-[#fcd38a]" role="status">
    <span class="flex items-center gap-2 font-semibold"><x-filament::icon icon="lucide-triangle-alert" class="size-4" />{{ __('Setup needed') }}</span>
    @foreach ($missing as $m)
        <a href="{{ $m['url'] }}" class="rounded-full bg-white/70 px-2.5 py-0.5 font-semibold underline-offset-2 hover:underline dark:bg-white/10">{{ $m['label'] }}</a>
    @endforeach
</div>
