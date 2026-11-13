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

Someone tried to create a Chronos account with this email, but you already have one. If it was you, just log in.

<x-mail::button :url="$loginUrl" align="left">
Log in
</x-mail::button>

<x-mail::button :url="$resetUrl" color="secondary" align="left">
Reset password
</x-mail::button>

**Wasn't you?** No action is needed. No new account was created and your account is safe.
</x-mail::message>
