{{-- Slider dots for a wsSlider() parent. --}}
@if ($count > 1)
    <div class="hx-dots" role="group" aria-label="{{ __('Slides') }}">
        @for ($i = 0; $i < $count; $i++)
            <button type="button" class="hx-dot" :class="index === {{ $i }} && 'is-active'" @click="go({{ $i }})" aria-label="{{ __('Go to slide :n', ['n' => $i + 1]) }}" :aria-current="(index === {{ $i }}).toString()"></button>
        @endfor
    </div>
@endif
