@if (session()->has('platform_impersonator'))
    <div class="flex flex-wrap items-center justify-center gap-3 bg-warning-500 px-4 py-2 text-sm font-semibold text-black" role="status">
        {{ __('You are logged in as :name.', ['name' => auth()->user()?->name]) }}
        <form method="POST" action="{{ route('platform.impersonate.stop') }}">@csrf<button type="submit" class="rounded-md bg-black/80 px-3 py-1 text-white">{{ __('Return to my account') }}</button></form>
    </div>
@endif
