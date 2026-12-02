{{-- "Viewing as …" banner on every back-office page while a platform admin is signed in as the owner. --}}
@php($imp = app(\App\Support\Tenancy\Impersonation::class))
@if ($imp->active())
    @php($t = \App\Models\Tenant::query()->find($imp->tenantId()))
    <div class="sticky top-0 z-40 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 bg-[#fde68a] px-4 py-2 text-sm font-semibold text-[#5c3d00]" role="status">
        <span>{{ __('Viewing as :owner · :restaurant', ['owner' => auth()->user()?->name, 'restaurant' => $t?->name]) }}</span>
        <span class="font-normal">{{ __('Everything you do is logged under your name.') }}</span>
        @if (session('notice'))<span class="basis-full text-center font-normal">{{ session('notice') }}</span>@endif
        <form method="POST" action="{{ route('impersonation.stop') }}">@csrf<button type="submit" class="rounded-full bg-[#5c3d00] px-3 py-1 text-xs font-bold text-white hover:bg-black">{{ __('Return to admin') }}</button></form>
    </div>
@endif
