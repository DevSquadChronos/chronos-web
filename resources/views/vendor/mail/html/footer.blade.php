@props(['reason' => null, 'settingsUrl' => null])
<tr>
<td>
<table class="footer" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="footer-cell" align="center">
@if ($reason)
<p class="footer-reason">{{ $reason }}</p>
@endif
<p class="footer-links">@if ($settingsUrl)<a href="{{ $settingsUrl }}" class="footer-link">Manage email settings</a> &nbsp;·&nbsp; @endif<a href="{{ config('app.url') }}" class="footer-link">Open Chronos</a></p>
<p class="footer-copyright">© {{ date('Y') }} DevSquad Time Tracker · Chronos</p>
</td>
</tr>
</table>
</td>
</tr>
