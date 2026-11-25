<x-mail::message :settings-url="route('profile.edit') . '#email-notifications'">
<x-slot:preheader>
{{ $organizationName }}, {{ $weekLabel }}
</x-slot:preheader>
<x-slot:reason>
You get this email every Monday because you're {{ $reasonRole }} of {{ $organizationName }} on Chronos.
</x-slot:reason>

<p class="label">Weekly team summary</p>
<h1>{{ $heading }}</h1>

<p>Here's how {{ $organizationName }} tracked time from {{ $weekLabel }}.</p>

<x-mail::table>
| Person | Hours | Target | Flags |
| :--- | :--- | :--- | :--- |
@foreach ($rows as $row)
| {{ $row['name'] }} | {{ $row['hours'] }} | {{ $row['target'] }} | @forelse ($row['flags'] as $flag)@if (!$loop->first) · @endif<span class="summary-flag">{{ $flag }}</span>@empty—@endforelse |
@endforeach
</x-mail::table>

<x-mail::button :url="$reportsUrl">
Open Reports
</x-mail::button>

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $reportsUrl }}]({{ $reportsUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
