@props(['url'])
{{-- Settings › Branding: the email header logo above the platform name. --}}
@php($logo = \App\Support\Mail\MailBrand::logo())
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block; text-decoration: none;">
@if ($logo)
<img src="{{ $logo }}" alt="" style="display: block; margin: 0 auto 8px; max-height: 56px; max-width: 220px; height: auto; border: 0;">
@endif
<span style="display: block;">{{ \App\Support\Mail\MailBrand::name() }}</span>
</a>
</td>
</tr>
