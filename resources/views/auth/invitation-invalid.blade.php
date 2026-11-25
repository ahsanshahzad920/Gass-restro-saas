<x-layouts.auth :title="__('This invitation is no longer valid')" :sub="__('It was used, replaced, cancelled or has expired. Ask the restaurant to send you a new one.')">
    <a class="button button-quiet" href="{{ route('login') }}">{{ __('Sign in') }}</a>
</x-layouts.auth>
