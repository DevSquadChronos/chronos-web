<x-mail::message>
<x-slot:preheader>
You've been invited to join {{ $organizationName }} on Chronos.
</x-slot:preheader>
<x-slot:reason>
You received this email because this address was invited to join {{ $organizationName }} on Chronos. If you weren't expecting it, you can ignore it.
</x-slot:reason>

<p class="label">Team invitation</p>
<h1>Join {{ $organizationName }} on Chronos</h1>

Hi there,

<p>You've been invited to join {{ $organizationName }} on Chronos.</p>

<x-mail::button :url="$url">
Accept invitation
</x-mail::button>

This invitation link expires in {{ $expiresInDays }} {{ Str::plural('day', $expiresInDays) }}, so accept it soon.

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
