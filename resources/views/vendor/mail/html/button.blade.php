@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php
    $backgroundColor = match ($color) {
        'success', 'green' => '#1f7a4d',
        'error', 'red' => '#b4473f',
        default => '#1f7a4d',
    };
@endphp
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button button-{{ $color }}" target="_blank" rel="noopener" style="display: inline-block; background-color: {{ $backgroundColor }}; border-radius: 9px; color: #ffffff; font-size: 15px; font-weight: 700; letter-spacing: 0.1px; padding: 13px 26px; text-decoration: none;">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
