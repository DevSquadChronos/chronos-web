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

<table class="summary" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<thead>
<tr><th class="summary-head">Person</th><th class="summary-head">Hours</th><th class="summary-head">Target</th><th class="summary-head">Flags</th></tr>
</thead>
<tbody>
@foreach ($rows as $row)
<tr><td class="summary-cell">{{ $row['name'] }}</td><td class="summary-cell summary-number">{{ $row['hours'] }}</td><td class="summary-cell summary-number">{{ $row['target'] }}</td><td class="summary-cell">@forelse ($row['flags'] as $flag)<span class="summary-flag">{{ $flag }}</span> @empty — @endforelse</td></tr>
@endforeach
</tbody>
</table>

<x-mail::button :url="$reportsUrl">
Open Reports
</x-mail::button>

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $reportsUrl }}]({{ $reportsUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
