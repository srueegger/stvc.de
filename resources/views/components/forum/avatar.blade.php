{{-- Avatar eines Forumsautors: Bild, sonst Initiale. Ohne Mitglied mit Profil ein neutrales Symbol.
     $user: Mitglied (media geladen) oder null; $label: angezeigter Name; $size: Pixel. --}}
@props(['user' => null, 'label' => '', 'size' => 40])
@php
    $src = $user !== null ? \App\Members\ProfilePresenter::avatar($user, $size > 96 ? 'profile' : 'thumb') : null;
@endphp
@if ($src !== null)
    <img src="{{ $src }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy" {{ $attributes->class('forum-avatar') }} style="--avatar: {{ $size }}px">
@elseif ($user !== null)
    <span aria-hidden="true" {{ $attributes->class('forum-avatar forum-avatar-initial') }} style="--avatar: {{ $size }}px">{{ \App\Members\ProfilePresenter::initial($label) }}</span>
@else
    <span aria-hidden="true" {{ $attributes->class('forum-avatar forum-avatar-ghost') }} style="--avatar: {{ $size }}px">
        <x-heroicon-o-user class="size-[55%]" />
    </span>
@endif
