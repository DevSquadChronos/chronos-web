<x-mail::message>
<x-slot:preheader>
A critical security event was detected on Chronos.
</x-slot:preheader>
<x-slot:reason>
You received this email because you are an admin of this Chronos workspace and a critical security event was detected.
</x-slot:reason>

<p class="label">Security alert</p>
<h1>Critical security event detected</h1>

Hi there,

<p>{{ $actorName }} triggered a critical security rule on their computer:</p>

<p><strong>{{ $ruleLabel }}</strong><br>
{{ $occurredAt->isoFormat('MMM D, YYYY [at] HH:mm') }} ({{ $timezone }})</p>

<x-mail::button :url="$investigateUrl">
Investigate
</x-mail::button>

<p>For security, the command itself is not included in this email. Open the Security page to review the full detail.</p>
</x-mail::message>
