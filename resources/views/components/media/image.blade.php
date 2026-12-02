@props([
    'media',
    // Fallback-Alt-Text (meist der Titel); die Bildunterschrift hat Vorrang.
    'alt' => '',
    'sizes' => null,
    'eager' => false,
    'conversion' => 'card',
])
@php
    use App\Support\MediaUrls;

    /** @var \Spatie\MediaLibrary\MediaCollections\Models\Media $media */
    $srcset = MediaUrls::srcset($media);
@endphp
<img
    src="{{ MediaUrls::src($media, $conversion) }}"
    @if ($srcset !== null) srcset="{{ $srcset }}" @if (filled($sizes)) sizes="{{ $sizes }}" @endif @endif
    alt="{{ MediaUrls::alt($media, $alt) }}"
    loading="{{ $eager ? 'eager' : 'lazy' }}"
    decoding="async"
    {{ $attributes }}
>
