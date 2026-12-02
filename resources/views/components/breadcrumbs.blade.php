@props([
    /** @var list<array{label: string, url: string|null}> */
    'items' => [],
])
@if ($items !== [])
    <nav aria-label="Brotkrumen" {{ $attributes->class('breadcrumbs') }}>
        <ol>
            @foreach ($items as $item)
                <li>
                    @if ($item['url'] !== null && ! $loop->last)
                        <a href="{{ $item['url'] }}">{{ $item['label'] }}</a>
                    @else
                        <span aria-current="page">{{ $item['label'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </nav>
@endif
