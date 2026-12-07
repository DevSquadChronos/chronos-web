<x-mail::message>
<x-slot:preheader>
{{ __("Use this link within :minutes minutes to choose a new password.", ['minutes' => $expiresInMinutes]) }}
</x-slot:preheader>
<x-slot:reason>
{{ __("You received this email because a password reset was requested for your Chronos account.") }}
</x-slot:reason>

<p class="label">{{ __("Account security") }}</p>
<h1>{{ __("Reset your password") }}</h1>

{{ $firstName ? __('Hi :name,', ['name' => $firstName]) : __('Hi there,') }}

{{ __("We received a request to reset the password for your Chronos account. Click below to choose a new one.") }}

<x-mail::button :url="$url">
{{ __("Choose a new password") }}
</x-mail::button>

{{ __("This password reset link will expire in :minutes minutes.", ['minutes' => $expiresInMinutes]) }}

{{ __("If you did not request a password reset, no further action is required.") }}

<x-slot:subcopy>
{{ __("Button not working? Paste this link into your browser:") }}
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
