@php
    // Branded footer: the live footer text (plain text, escaped, line breaks kept), then the
    // copyright line with the college name. The default slot (which names config('app.name')) is not used.
    $footerText = (string) (\App\Support\Appearance\Appearance::live()['footer']['text'] ?? '');
    $collegeName = (string) \App\Support\Settings::get('college_name');
@endphp
<tr>
<td>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
@if (trim($footerText) !== '')
<p>{!! nl2br(e($footerText), false) !!}</p>
@endif
<p>© {{ date('Y') }} {{ $collegeName }}. {{ __('All rights reserved.') }}</p>
</td>
</tr>
</table>
</td>
</tr>
