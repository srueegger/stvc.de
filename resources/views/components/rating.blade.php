@props([
    'value' => null,
    'max' => 10,
])
@php
    $max = max(1, (int) $max);
    $number = is_numeric($value) ? (float) $value : null;
@endphp
@if ($number !== null)
    @php
        $text = \Illuminate\Support\Number::format($number, maxPrecision: 1, locale: 'de').' von '.$max;
        $filled = (int) round(max(0, min($max, $number)));
    @endphp
    <span {{ $attributes->class('inline-flex items-center gap-2') }} role="img" aria-label="{{ $text }}" data-test="rating">
        <span class="text-sm font-semibold">{{ $text }}</span>
        <span aria-hidden="true" class="inline-flex gap-px">
            @for ($i = 1; $i <= $max; $i++)
                <span class="block h-2 w-1.5 rounded-sm {{ $i <= $filled ? 'bg-accent-bg' : 'bg-line3' }}"></span>
            @endfor
        </span>
    </span>
@endif
