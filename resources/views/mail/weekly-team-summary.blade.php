<x-mail::message :settings-url="route('profile.edit') . '#email-notifications'">
<x-slot:preheader>
{{ $organizationName }}, {{ $weekLabel }}
</x-slot:preheader>
<x-slot:reason>
{{ $reasonText }}
</x-slot:reason>

<p class="label">{{ __('Weekly team summary') }}</p>
<h1>{{ $title }}</h1>

<p class="summary-sub">@if ($coversOwnProjects) {{ $organizationName }} · @endif {{ $weekLabel }}</p>

<table class="tiles" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="tile" width="33%">
<p class="tile-label">{{ __('People') }}</p>
<p class="tile-value">{{ $overview['people'] }}</p>
<p class="tile-detail">{{ __(':onTrack on track · :flagged need attention', ['onTrack' => $overview['onTrack'], 'flagged' => $flaggedCount]) }}</p>
</td>
<td class="tile" width="33%">
<p class="tile-label">{{ __('Vs previous week') }}</p>
<p class="tile-value">@if ($overview['change'] === null) — @elseif ($overview['change'] === 0) 0% @elseif ($overview['change'] > 0) <span class="change-up">&#9650;&#65038; {{ $overview['change'] }}%</span> @else <span class="change-down">&#9660;&#65038; {{ abs($overview['change']) }}%</span> @endif</p>
<p class="tile-detail">{{ __(':tracked · :previous the week before', ['tracked' => $overview['tracked'], 'previous' => $overview['previous']]) }}</p>
</td>
<td class="tile" width="33%">
<p class="tile-label">{{ __('Manual time') }}</p>
<p class="tile-value">{{ $overview['manualPercent'] }}%</p>
<p class="tile-detail">{{ __(':hours added by hand', ['hours' => $overview['manual']]) }}</p>
</td>
</tr>
</table>

<p class="section-title">{{ __('Where time went') }}</p>

<table class="bars" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach ($overview['split'] as $part)
<tr><td class="bar-label">{{ $part['label'] }} · {{ $part['hours'] }}</td><td class="bar-cell"><table class="bar-track" width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr><td class="bar-fill bar-fill-{{ $part['tone'] }}" width="{{ max(1, $part['percent']) }}%"></td><td></td></tr></table></td><td class="bar-value"> {{ $part['percent'] }}%</td></tr>
@endforeach
</table>

<p class="summary-note">{{ __('Out of :hours tracked.', ['hours' => $overview['tracked']]) }}</p>

<p class="section-title">{{ __('Needs attention (:count)', ['count' => $flaggedCount]) }}</p>

@if ($flaggedCount === 0)
<p>{{ __('Everyone is on track: no missing workdays, nobody under 92% of their target and no high manual time.') }}</p>
@else
<p class="summary-counts">{{ $flagCounts }}</p>

<x-mail::table>
| {{ __('Person') }} | {{ __('Hours') }} | {{ __('Target') }} | {{ __('Flags') }} |
| :--- | :--- | :--- | :--- |
@foreach ($rows as $row)
| {!! str_replace('|', '&#124;', e($row['name'])) !!} | {{ $row['hours'] }} | {{ $row['target'] }} | @foreach ($row['flags'] as $flag)@if (!$loop->first) · @endif<span class="summary-flag">{{ $flag }}</span>@endforeach |
@endforeach
</x-mail::table>
@endif

@if ($moreCount > 0)
<p>{{ trans_choice('{1} +:count more person needs attention. See everyone in Reports.|[2,*] +:count more people need attention. See everyone in Reports.', $moreCount, ['count' => $moreCount]) }}</p>
@endif

<x-mail::button :url="$reportsUrl">
{{ __('Open Reports') }}
</x-mail::button>

<x-slot:subcopy>
{{ __('Button not working? Paste this link into your browser:') }}
<span class="break-all">[{{ $reportsUrl }}]({{ $reportsUrl }})</span>
</x-slot:subcopy>
</x-mail::message>
