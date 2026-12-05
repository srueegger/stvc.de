@props([
    'label' => '',
])
{{-- Gestalteter Platzhalter ohne Bild (dekorativ, der Titel steht daneben). --}}
<div aria-hidden="true" {{ $attributes->class('media-placeholder') }}>
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="4" width="18" height="16" rx="2" /><circle cx="9" cy="10" r="2" /><path d="M21 17l-5-5-8 8" /></svg>
    @if (filled($label))
        <span>{{ $label }}</span>
    @endif
</div>
