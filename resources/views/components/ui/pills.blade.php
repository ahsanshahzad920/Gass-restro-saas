@props(['legend', 'name', 'options', 'value' => null, 'showLegend' => true])
<fieldset {{ $attributes }}>
    <legend class="{{ $showLegend ? 'mb-1.5 font-semibold' : 'sr-only' }}">{{ $legend }}</legend>
    <div class="flex flex-wrap gap-2">
        @foreach ($options as $key => $text)<label class="pill"><input type="radio" name="{{ $name }}" value="{{ $key }}" @checked((string) $value === (string) $key)><span>{{ $text }}</span></label>@endforeach
    </div>
</fieldset>
