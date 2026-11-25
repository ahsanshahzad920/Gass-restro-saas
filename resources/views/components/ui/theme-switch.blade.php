<div {{ $attributes->class('switcher') }} role="group" aria-label="{{ __('Theme') }}">
    @foreach (['light' => ['sun', __('Light')], 'dark' => ['moon', __('Dark')], 'system' => ['monitor', __('Auto')]] as $value => [$icon, $text])<button type="button" data-theme-set="{{ $value }}" aria-pressed="false"><x-ui.icon :name="$icon" class="size-4" />{{ $text }}</button>@endforeach
</div>
