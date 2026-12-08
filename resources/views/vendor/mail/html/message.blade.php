@props(['settingsUrl' => null])
<x-mail::layout>
{{-- Preheader --}}
@isset($preheader)
<x-slot:preheader>
{{ $preheader }}
</x-slot:preheader>
@endisset

{{-- Header --}}
<x-slot:header>
<x-mail::header />
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer :reason="$reason ?? null" :settings-url="$settingsUrl ?? null" />
</x-slot:footer>
</x-mail::layout>
