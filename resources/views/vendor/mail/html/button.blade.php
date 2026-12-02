@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
{{-- Solid button in the platform primary colour (inline styles, so it survives clients that drop <style>), with the link as plain text below for clients that block buttons. --}}
@php($brand = \App\Support\Mail\MailBrand::color())
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td bgcolor="{{ $color === 'primary' ? $brand : '' }}" style="border-radius: 6px;{{ $color === 'primary' ? ' background-color: '.$brand.';' : '' }}">
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener" @if ($color === 'primary') style="background-color: {{ $brand }}; border: 0; border-color: {{ $brand }}; border-style: solid; border-width: 10px 22px; border-radius: 6px; color: #ffffff; display: inline-block; font-weight: 600; text-decoration: none;" @endif>{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
<tr>
<td align="{{ $align }}" style="padding-top: 10px; font-size: 12px; line-height: 1.5; color: #6b7280; word-break: break-all;">
{{ __('Button not working? Copy this link into your browser:') }}<br>
<a href="{{ $url }}" style="color: #6b7280;">{{ $url }}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
