@props(['settingsUrl' => null])
<x-mail::layout>
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="config('app.url')">
Chronos
</x-mail::header>
</x-slot:header>

{{-- Body --}}
{{ $slot }}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{{ $subcopy }}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer>
@isset($reason)
{{ $reason }}

@endisset
@if ($settingsUrl)
{{ __('Manage email settings') }}: {{ $settingsUrl }}
@endif
{{ __('Open Chronos') }}: {{ config('app.url') }}

© {{ date('Y') }} DevSquad Time Tracker · Chronos
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
