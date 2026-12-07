<x-mail::message>
<x-slot:preheader>
{{ __("You've been invited to join :organization on Chronos.", ['organization' => $organizationName]) }}
</x-slot:preheader>
<x-slot:reason>
{{ __("You received this email because this address was invited to join :organization on Chronos. If you weren't expecting it, you can ignore it.", ['organization' => $organizationName]) }}
</x-slot:reason>

<p class="label">{{ __("Team invitation") }}</p>
<h1>{{ __("Join :organization on Chronos", ['organization' => $organizationName]) }}</h1>

{{ __("Hi there,") }}

<p>{{ __("You've been invited to join :organization on Chronos.", ['organization' => $organizationName]) }}</p>

<x-mail::button :url="$url">
{{ __("Accept invitation") }}
</x-mail::button>

{{ trans_choice('This invitation link expires in :count day, so accept it soon.|This invitation link expires in :count days, so accept it soon.', $expiresInDays, ['count' => $expiresInDays]) }}

<x-slot:subcopy>
{{ __("Button not working? Paste this link into your browser:") }}
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
