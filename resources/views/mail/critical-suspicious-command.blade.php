<x-mail::message>
<x-slot:preheader>
{{ __('A critical security event was detected on Chronos.') }}
</x-slot:preheader>
<x-slot:reason>
{{ __('You received this email because you are an admin of this Chronos workspace and a critical security event was detected.') }}
</x-slot:reason>

<p class="label">{{ __('Security alert') }}</p>
<h1>{{ __('Critical security event detected') }}</h1>

{{ __('Hi there,') }}

<p>{{ __(':name triggered a critical security rule on their computer:', ['name' => $actorName]) }}</p>

<p><strong>{{ $ruleLabel }}</strong><br>
{{ __(':date at :time', ['date' => $occurredAt->copy()->locale(app()->getLocale())->isoFormat('ll'), 'time' => $occurredAt->format('H:i')]) }} ({{ $timezone }})</p>

<x-mail::button :url="$investigateUrl">
{{ __('Investigate') }}
</x-mail::button>

<p>{{ __('For security, the command itself is not included in this email. Open the Security page to review the full detail.') }}</p>
</x-mail::message>
