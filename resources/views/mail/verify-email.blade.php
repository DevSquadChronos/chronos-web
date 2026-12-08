<x-mail::message>
<x-slot:preheader>
{{ __("One click and your Chronos workspace is ready.") }}
</x-slot:preheader>
<x-slot:reason>
{{ __("You received this email because this address was used to sign up for Chronos.") }}
</x-slot:reason>

<p class="label">{{ __("Almost there") }}</p>
<h1>{{ __("Confirm your email to start tracking") }}</h1>

{{ $firstName ? __('Hi :name,', ['name' => $firstName]) : __('Hi there,') }}

{{ __("Thanks for signing up for Chronos. Confirm your email address to finish setting up your account.") }}

<x-mail::button :url="$url">
{{ __("Verify email address") }}
</x-mail::button>

{{ __("This link expires in :minutes minutes. Didn't sign up? You can ignore this email.", ['minutes' => $expiresInMinutes]) }}

<x-slot:subcopy>
{{ __("Button not working? Paste this link into your browser:") }}
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
