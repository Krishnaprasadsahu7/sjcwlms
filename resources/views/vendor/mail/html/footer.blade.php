@php
    // Branded footer: the live footer text (plain text, escaped, line breaks kept), then the
    // copyright line with the live college name (the same version as the logo, so queued mail never mixes them).
    // The default slot (which names config('app.name')) is not used.
    $appearance = \App\Support\Appearance\Appearance::live();
    $footerText = (string) ($appearance['footer']['text'] ?? '');
    $collegeName = (string) $appearance['identity']['college_name'];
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
