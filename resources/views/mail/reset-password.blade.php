<x-mail::message>
<x-slot:preheader>
Use this link within {{ $expiresInMinutes }} minutes to choose a new password.
</x-slot:preheader>
<x-slot:reason>
You received this email because a password reset was requested for your Chronos account.
</x-slot:reason>

<p class="label">Account security</p>
<h1>Reset your password</h1>

Hi {{ $firstName ?: 'there' }},

We received a request to reset the password for your Chronos account. Click below to choose a new one.

<x-mail::button :url="$url" align="left">
Choose a new password
</x-mail::button>

<table class="details" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="details-label">Requested</td>
<td class="details-value">{{ $requestedAt }}</td>
</tr>
<tr>
<td class="details-label">Link expires</td>
<td class="details-value">in {{ $expiresInMinutes }} minutes</td>
</tr>
</table>

<x-mail::panel>
**Didn't ask for this?** Your password hasn't changed. You can safely ignore this email.
</x-mail::panel>

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
