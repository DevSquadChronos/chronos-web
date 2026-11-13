<x-mail::message>
<x-slot:preheader>
Someone tried to create a new account with your email address.
</x-slot:preheader>
<x-slot:reason>
You received this security notice because your email address is registered with Chronos.
</x-slot:reason>

<p class="label">Security notice</p>
<h1>Someone tried to sign up with your email</h1>

Hi {{ $firstName ?: 'there' }},

Someone just tried to create an account using this email address, which is already registered.

If that was you, you can log in or reset your password below.

<x-mail::button :url="$loginUrl">
Log in
</x-mail::button>

Forgot your password? [Reset it here]({{ $resetUrl }}).

If you did not attempt this, no action is needed. Your account is safe.

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $loginUrl }}]({{ $loginUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
