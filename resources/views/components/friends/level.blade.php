{{-- Stufe einer Freundschaft: Farbband und Name. Die Farbe ist nur Zierde, der Name trägt die Information.
     $level: 1 bis 5. --}}
@props(['level'])
@php
    $friendLevel = \App\Community\Friends\FriendLevel::tryFrom((int) $level);
@endphp
@if ($friendLevel !== null)
    <span {{ $attributes->class(['friends-level', $friendLevel->color()]) }}>
        <span class="friends-level-band" aria-hidden="true"></span>
        <span class="friends-level-name">{{ $friendLevel->label() }}</span>
    </span>
@endif
