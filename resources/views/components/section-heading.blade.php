@props([
    'level' => 2,
])
@php
    $tag = 'h'.max(2, min(6, (int) $level));
@endphp
<{{ $tag }} {{ $attributes->class('section-heading') }}><span>{{ $slot }}</span></{{ $tag }}>
