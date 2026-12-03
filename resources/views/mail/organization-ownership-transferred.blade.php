<x-mail::message>
<x-slot:preheader>
@if ($isNewOwner)
You are now the owner of {{ $organizationName }} on Chronos.
@else
You transferred ownership of {{ $organizationName }} to {{ $newOwnerName }}.
@endif
</x-slot:preheader>
<x-slot:reason>
You received this email because the ownership of {{ $organizationName }} on Chronos changed. If you didn't expect this change, contact the organization's new owner or our support team.
</x-slot:reason>

<p class="label">Ownership transferred</p>
@if ($isNewOwner)
<h1>You are now the owner of {{ $organizationName }}</h1>

Hi {{ $newOwnerName }},

@if ($previousOwnerDeletedAccount)
<p>{{ $previousOwnerName }} deleted their Chronos account and chose you as the new owner of {{ $organizationName }}. You can now manage every setting of the organization, including transferring or deleting it.</p>
@else
<p>{{ $previousOwnerName }} transferred ownership of {{ $organizationName }} to you. You can now manage every setting of the organization, including transferring or deleting it.</p>
@endif
@else
<h1>You are now an Admin of {{ $organizationName }}</h1>

Hi {{ $previousOwnerName }},

<p>You transferred ownership of {{ $organizationName }} to {{ $newOwnerName }}. You keep access to the organization as an Admin.</p>
@endif

<x-mail::button :url="$url">
Open {{ $organizationName }}
</x-mail::button>

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
