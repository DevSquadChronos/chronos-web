<x-mail::message>
<x-slot:preheader>
{{ $inviterName }} invited you to track time with {{ $organizationName }} on Chronos.
</x-slot:preheader>
<x-slot:reason>
You received this invitation because {{ $inviterName }} entered this address in Chronos. If you weren't expecting it, you can ignore it.
</x-slot:reason>

<p class="label">Team invitation</p>
<h1>Join {{ $organizationName }} on Chronos</h1>

<table class="badge" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="badge-initials">{{ $organizationInitials }}</td>
<td class="badge-name">{{ $organizationName }}</td>
</tr>
</table>

<p><strong class="badge-inviter">{{ $inviterName }}</strong> invited you to join {{ $organizationName }} on Chronos to track time and manage projects with the team.</p>

<x-mail::button :url="$url" align="left">
Accept invitation
</x-mail::button>

<table class="details" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="details-label">Your role</td>
<td class="details-value">{{ $roleName }}</td>
</tr>
<tr>
<td class="details-label">Invited by</td>
<td class="details-value">{{ $inviterName }} ({{ $inviterEmail }})</td>
</tr>
<tr>
<td class="details-label">Invitation expires</td>
<td class="details-value">in {{ $expiresInDays }} {{ Str::plural('day', $expiresInDays) }}</td>
</tr>
</table>

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
