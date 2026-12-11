<x-mail::message>
<x-slot:preheader>
@if ($isNewOwner)
{{ __('You are now the owner of :organization on Chronos.', ['organization' => $organizationName]) }}
@else
{{ __('You transferred ownership of :organization to :name.', ['organization' => $organizationName, 'name' => $newOwnerName]) }}
@endif
</x-slot:preheader>
<x-slot:reason>
{{ __("You received this email because the ownership of :organization on Chronos changed. If you didn't expect this change, contact the organization's new owner or our support team.", ['organization' => $organizationName]) }}
</x-slot:reason>

<p class="label">{{ __('Ownership transferred') }}</p>
@if ($isNewOwner)
<h1>{{ __('You are now the owner of :organization', ['organization' => $organizationName]) }}</h1>

{{ __('Hi :name,', ['name' => $newOwnerName]) }}

@if ($previousOwnerDeletedAccount)
<p>{{ __(':name deleted their Chronos account and chose you as the new owner of :organization. You can now manage every setting of the organization, including transferring or deleting it.', ['name' => $previousOwnerName, 'organization' => $organizationName]) }}</p>
@else
<p>{{ __(':name transferred ownership of :organization to you. You can now manage every setting of the organization, including transferring or deleting it.', ['name' => $previousOwnerName, 'organization' => $organizationName]) }}</p>
@endif
@else
<h1>{{ __('You are now an Admin of :organization', ['organization' => $organizationName]) }}</h1>

{{ __('Hi :name,', ['name' => $previousOwnerName]) }}

<p>{{ __('You transferred ownership of :organization to :name. You keep access to the organization as an Admin.', ['organization' => $organizationName, 'name' => $newOwnerName]) }}</p>
@endif

<x-mail::button :url="$url">
{{ __('Open :organization', ['organization' => $organizationName]) }}
</x-mail::button>

<x-slot:subcopy>
{{ __('Button not working? Paste this link into your browser:') }}
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
