@props([
    'model',
    // Beschriftung des Platzhalters und Alt-Text-Rückfall, falls kein eigener alt.
    'label',
    // Alt-Text-Rückfall des Bildes (Bildunterschrift hat Vorrang); ohne Angabe $label.
    'alt' => null,
    'conversion' => 'card',
    'sizes' => null,
    'eager' => false,
])
@php
    /** @var \Spatie\MediaLibrary\HasMedia $model */
    // Listen laden die media-Relation eager (->with('media')); getFirstMedia nutzt sie dann.
    $cover = $model->getFirstMedia('cover');
@endphp
@if ($cover !== null)
    <x-media.image :media="$cover" :alt="$alt ?? $label" :sizes="$sizes" :eager="$eager" :conversion="$conversion" {{ $attributes }} />
@else
    <x-media.placeholder :label="$label" {{ $attributes }} />
@endif
