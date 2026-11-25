<x-layouts.site :title="__('My account')" narrow>
    <h1 class="text-3xl font-extrabold">{{ __('Hello, :name', ['name' => $customer->name]) }}</h1>
    <p class="mt-2 break-all text-ink-soft">{{ $customer->email }}</p>
    @if ($customer->email_verified_at === null)
        <div class="card mt-6"><p>{{ __('Confirm your email to see earlier orders here.') }}</p>
            <form method="POST" action="{{ route('tenant.verification.send') }}" class="mt-3">@csrf<button type="submit" class="button button-quiet">{{ __('Send the link again') }}</button></form></div>
    @endif
    <form method="POST" action="{{ route('tenant.logout') }}" class="mt-6">@csrf<button type="submit" class="button button-quiet">{{ __('Sign out') }}</button></form>
</x-layouts.site>
