@props(['time' => null, 'prefix' => ''])
@if ($time !== null){{ $prefix }}<time datetime="{{ $time->toIso8601String() }}" title="{{ \App\View\ForumFormat::full($time) }}">{{ \App\View\ForumFormat::when($time) }}</time>@endif
