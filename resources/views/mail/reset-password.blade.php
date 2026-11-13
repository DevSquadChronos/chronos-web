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

<x-mail::button :url="$url">
Choose a new password
</x-mail::button>

This password reset link will expire in {{ $expiresInMinutes }} minutes.

If you did not request a password reset, no further action is required.

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
