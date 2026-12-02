{{-- A phone frame around a 390 px screenshot. $src. --}}
<div class="relative w-60 rounded-[2.6rem] border-[10px] border-[#0b0d1c] bg-[#0b0d1c] shadow-2xl sm:w-64">
    <span class="absolute start-1/2 top-2 z-10 h-5 w-20 -translate-x-1/2 rounded-full bg-[#0b0d1c]"></span>
    <div class="overflow-hidden rounded-[2rem] bg-white">
        @if ($src)
            <img src="{{ $src }}" alt="" class="block aspect-[390/844] w-full object-cover object-top" width="390" height="844" loading="lazy">
        @else
            <div class="aspect-[390/844] bg-paper"></div>
        @endif
    </div>
</div>
