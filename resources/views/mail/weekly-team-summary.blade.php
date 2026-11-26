<x-mail::message :settings-url="route('profile.edit') . '#email-notifications'">
<x-slot:preheader>
{{ $organizationName }}, {{ $weekLabel }}
</x-slot:preheader>
<x-slot:reason>
You get this email every Monday because you're {{ $reasonRole }} of {{ $organizationName }} on Chronos.
</x-slot:reason>

<p class="label">Weekly team summary</p>
<h1>@if ($coversOwnProjects) Your projects last week @else {{ $organizationName }} last week @endif</h1>

<p class="summary-sub">@if ($coversOwnProjects) {{ $organizationName }} · @endif {{ $weekLabel }}</p>

<table class="tiles" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="tile" width="33%">
<p class="tile-label">People</p>
<p class="tile-value">{{ $overview['people'] }}</p>
<p class="tile-detail">{{ $overview['onTrack'] }} on track · {{ $flaggedCount }} need attention</p>
</td>
<td class="tile" width="33%">
<p class="tile-label">Vs previous week</p>
<p class="tile-value">@if ($overview['change'] === null) — @elseif ($overview['change'] === 0) 0% @elseif ($overview['change'] > 0) <span class="change-up">&#9650;&#65038; {{ $overview['change'] }}%</span> @else <span class="change-down">&#9660;&#65038; {{ abs($overview['change']) }}%</span> @endif</p>
<p class="tile-detail">{{ $overview['tracked'] }} · {{ $overview['previous'] }} the week before</p>
</td>
<td class="tile" width="33%">
<p class="tile-label">Manual time</p>
<p class="tile-value">{{ $overview['manualPercent'] }}%</p>
<p class="tile-detail">{{ $overview['manual'] }} added by hand</p>
</td>
</tr>
</table>

<p class="section-title">Where time went</p>

<table class="bars" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($timeSplit['parts'] as $part)
<tr><td class="bar-label">{{ $part['label'] }} · {{ $part['hours'] }}</td><td class="bar-cell"><table class="bar-track" width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td class="bar-fill bar-fill-{{ $part['tone'] }}" width="{{ max(1, $part['percent']) }}%"></td><td></td></tr></table></td><td class="bar-value">{{ $part['percent'] }}%</td></tr>
@endforeach
</table>

<p class="summary-note">Out of {{ $timeSplit['total'] }} tracked.</p>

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
