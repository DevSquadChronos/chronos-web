<x-mail::message :settings-url="route('profile.edit') . '#email-notifications'">
<x-slot:preheader>
{{ $organizationName }}, {{ $weekLabel }}
</x-slot:preheader>
<x-slot:reason>
You get this email every Monday because you're {{ $reasonRole }} of {{ $organizationName }} on Chronos.
</x-slot:reason>

<p class="label">Weekly team summary</p>
<h1>Your team last week</h1>

<p class="summary-sub">{{ $organizationName }} · {{ $weekLabel }}</p>

<table class="tiles" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="tile" width="50%">
<p class="tile-label">Hours tracked</p>
<p class="tile-value">{{ $overview['tracked'] }}</p>
<p class="tile-detail">of {{ $overview['target'] }} target @if ($overview['percent'] !== null) · {{ $overview['percent'] }}% @endif</p>
</td>
<td class="tile" width="50%">
<p class="tile-label">People</p>
<p class="tile-value">{{ $overview['people'] }}</p>
<p class="tile-detail">{{ $overview['onTrack'] }} on track · {{ $flaggedCount }} need attention</p>
</td>
</tr>
<tr>
<td class="tile" width="50%">
<p class="tile-label">Vs previous week</p>
<p class="tile-value">@if ($overview['change'] === null) — @elseif ($overview['change'] === 0) 0% @elseif ($overview['change'] > 0) <span class="change-up">&#9650;&#65038; {{ $overview['change'] }}%</span> @else <span class="change-down">&#9660;&#65038; {{ abs($overview['change']) }}%</span> @endif</p>
<p class="tile-detail">{{ $overview['previous'] }} the week before</p>
</td>
<td class="tile" width="50%">
<p class="tile-label">Manual time</p>
<p class="tile-value">{{ $overview['manualPercent'] }}%</p>
<p class="tile-detail">{{ $overview['manual'] }} added by hand</p>
</td>
</tr>
</table>

<p class="section-title">Hours by day</p>

<table class="bars" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($days as $day)
<tr><td class="bar-label">{{ $day['label'] }} · {{ $day['hours'] }}</td><td class="bar-cell"><table class="bar-track" width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td class="{{ $day['busiest'] ? 'bar-fill bar-fill-busiest' : 'bar-fill' }}" width="{{ max(1, $day['percent']) }}%"></td><td></td></tr></table></td></tr>
@endforeach
</table>

@foreach ($days as $day)
@if ($day['busiest'])
<p class="summary-note">Busiest day: {{ $day['label'] }}, {{ $day['hours'] }}.</p>
@endif
@endforeach

@if ($projects !== [])
<p class="section-title">Top projects</p>

<x-mail::table>
| Project | Hours | Share |
| :--- | :--- | :--- |
@foreach ($projects as $project)
| {{ $project['name'] }} | {{ $project['hours'] }} | {{ $project['percent'] }}% |
@endforeach
</x-mail::table>
@endif

<p class="section-title">Needs attention ({{ $flaggedCount }})</p>

@if ($flaggedCount === 0)
<p>Everyone is on track: no missing workdays, nobody under 92% of their target and no high manual time.</p>
@else
<p class="summary-counts">{{ $flagCounts }}</p>

<x-mail::table>
| Person | Hours | Target | Flags |
| :--- | :--- | :--- | :--- |
@foreach ($rows as $row)
| {{ $row['name'] }} | {{ $row['hours'] }} | {{ $row['target'] }} | @foreach ($row['flags'] as $flag)@if (!$loop->first) · @endif<span class="summary-flag">{{ $flag }}</span>@endforeach |
@endforeach
</x-mail::table>
@endif

@if ($moreCount > 0)
<p>+{{ $moreCount }} more {{ $moreCount === 1 ? 'person needs' : 'people need' }} attention. See everyone in Reports.</p>
@endif

<x-mail::button :url="$reportsUrl">
Open Reports
</x-mail::button>

<x-slot:subcopy>
Button not working? Paste this link into your browser:
<span class="break-all">[{{ $reportsUrl }}]({{ $reportsUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
