<form method="post" action="{{ route('tenant.site.newsletter') }}" class="grid gap-2">
    <input type="text" name="website" class="hidden" tabindex="-1" autocomplete="off" aria-hidden="true">
    <div class="flex flex-col gap-2 sm:flex-row">
        <label class="sr-only" for="newsletter-email-{{ $id ?? 'main' }}">{{ __('Email') }}</label>
        <input id="newsletter-email-{{ $id ?? 'main' }}" type="email" name="email" required maxlength="160" autocomplete="email" placeholder="{{ __('Your email') }}" class="ws-input flex-1">
        <button type="submit" class="ws-btn ws-btn-solid">{{ __('Subscribe') }}</button>
    </div>
    @if (session('subscribed'))<p class="text-sm" role="status">{{ session('subscribed') }}</p>@endif
</form>
