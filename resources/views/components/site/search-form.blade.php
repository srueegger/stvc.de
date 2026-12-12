@props([
    'id' => 'site-search',
    'value' => null,
    // Name der Landmark; je Seite eindeutig (axe landmark-unique).
    'name' => 'Website durchsuchen',
])
<form role="search" aria-label="{{ $name }}" method="get" action="{{ \App\Routing\ContentUrl::overview('search') }}" {{ $attributes->class('flex flex-col gap-1') }}>
    <label for="{{ $id }}" class="text-sm font-semibold text-text2">Im STVC suchen</label>
    <div class="flex gap-2">
        <input id="{{ $id }}" type="search" name="q" value="{{ $value }}" class="field" autocomplete="off">
        <button type="submit" class="button-primary">Suchen</button>
    </div>
</form>
