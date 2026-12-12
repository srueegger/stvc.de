@props([
    'model',
    'label',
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
    <x-media.image :media="$cover" :alt="$label" :sizes="$sizes" :eager="$eager" :conversion="$conversion" {{ $attributes }} />
@else
    <x-media.placeholder :label="$label" {{ $attributes }} />
@endif
