{{-- A browser window around a screenshot. $src, $host, optional $eager. --}}
<div class="overflow-hidden rounded-2xl border border-line bg-white shadow-[0_30px_60px_-30px_rgb(22_26_51/.45)]">
    <div class="flex items-center gap-1.5 border-b border-line bg-paper px-3 py-2.5">
        <span class="size-2.5 rounded-full bg-tomato/70"></span><span class="size-2.5 rounded-full bg-line"></span><span class="size-2.5 rounded-full bg-line"></span>
        <span class="ms-3 truncate rounded-md bg-white px-3 py-1 text-[11px] text-ink-soft">{{ $host }}</span>
    </div>
    @if ($src)
        <img src="{{ $src }}" alt="" class="block aspect-[16/10] w-full object-cover object-top" width="1440" height="900" @if ($eager ?? false) loading="eager" fetchpriority="high" @else loading="lazy" @endif>
    @else
        <div class="aspect-[16/10] bg-gradient-to-br from-tomato-50 to-paper"></div>
    @endif
</div>
