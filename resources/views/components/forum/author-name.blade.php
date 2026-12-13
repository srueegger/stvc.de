@props(['url' => null, 'label'])
@if ($url !== null)<a href="{{ $url }}">{{ $label }}</a>@else{{ $label }}@endif
