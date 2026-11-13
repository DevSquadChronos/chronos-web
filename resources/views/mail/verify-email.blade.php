<x-mail::message>
<x-slot:preheader>
One click and your Chronos workspace is ready.
</x-slot:preheader>
<x-slot:reason>
You received this email because this address was used to sign up for Chronos.
</x-slot:reason>

<p class="label">Almost there</p>
<h1>Confirm your email to start tracking</h1>

Hi {{ $firstName ?: 'there' }},

Thanks for signing up for Chronos. Confirm your email address to finish setting up your account.

<x-mail::button :url="$url" align="left">
Verify email address
</x-mail::button>

This link expires in {{ $expiresInMinutes }} minutes. Didn't sign up? You can ignore this email.

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
