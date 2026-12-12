@props([
    'html' => null,
])
@if (filled($html))
<div class="rich-text">{!! \App\Support\HtmlSanitizer::clean($html) !!}</div>
@endif
