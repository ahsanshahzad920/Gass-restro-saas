<x-layouts.auth :title="__('Check your inbox')" :sub="__('We sent a link to :email. Open it to confirm your address.', ['email' => auth()->user()->email])">
    @if (session('status') === 'verification-link-sent')
        <div role="status" class="mb-5 rounded-control border border-basil-300 bg-basil-50 px-4 py-3 font-medium text-basil-900">{{ __('A new link is on its way.') }}</div>
    @endif
    <div class="flex flex-wrap gap-3">
        <form method="POST" action="{{ route('verification.send') }}">@csrf<button type="submit" class="button button-primary">{{ __('Send it again') }}</button></form>
        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="button button-quiet">{{ __('Sign out') }}</button></form>
    </div>
</x-layouts.auth>
