<x-mail::message>
<x-slot:preheader>
{{ __("Someone tried to create a new account with your email address.") }}
</x-slot:preheader>
<x-slot:reason>
{{ __("You received this security notice because your email address is registered with Chronos.") }}
</x-slot:reason>

<p class="label">{{ __("Security notice") }}</p>
<h1>{{ __("Someone tried to sign up with your email") }}</h1>

{{ $firstName ? __('Hi :name,', ['name' => $firstName]) : __('Hi there,') }}

{{ __("Someone just tried to create an account using this email address, which is already registered.") }}

{{ __("If that was you, you can log in or reset your password below.") }}

<x-mail::button :url="$loginUrl">
{{ __("Sign in") }}
</x-mail::button>

{{ __('Forgot your password?') }} [{{ __('Reset it here') }}]({{ $resetUrl }}).

{{ __("If you did not attempt this, no action is needed. Your account is safe.") }}

<x-slot:subcopy>
{{ __("Button not working? Paste this link into your browser:") }}
<span class="break-all">[{{ $loginUrl }}]({{ $loginUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
