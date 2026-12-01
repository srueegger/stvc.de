<span style="display: inline-flex; align-items: center; gap: 0.5rem;">
    <span>Status:</span>
    <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>
    @if ($publishedAt)
        <span>{{ $publishedAt->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</span>
    @endif
</span>
