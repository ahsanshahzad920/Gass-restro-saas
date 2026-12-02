@php($cta = \App\Support\Mail\MailBrand::action($body))
<x-mail::message>
{!! $cta['body'] !!}

@if ($cta['url'])
<x-mail::button :url="$cta['url']">
{{ $cta['label'] }}
</x-mail::button>
@endif
</x-mail::message>
