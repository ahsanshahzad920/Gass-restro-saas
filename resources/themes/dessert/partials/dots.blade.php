@if ($count > 1)
    <div class="dz-dots" role="group" aria-label="{{ __('Slides') }}">
        @for ($i = 0; $i < $count; $i++)
            <button type="button" class="dz-dot" :class="index === {{ $i }} && 'is-active'" @click="go({{ $i }})" aria-label="{{ __('Go to slide :n', ['n' => $i + 1]) }}" :aria-current="(index === {{ $i }}).toString()"></button>
        @endfor
    </div>
@endif
