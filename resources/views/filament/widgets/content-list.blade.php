<x-filament-widgets::widget>
    <x-filament::section :heading="$heading">
        @forelse ($rows as $row)
            <div class="flex items-center justify-between gap-4 py-2 text-sm">
                <div class="min-w-0">
                    <span class="text-gray-500 dark:text-gray-400">{{ $row['type'] }}</span>
                    <a href="{{ $row['url'] }}" class="font-medium text-primary-600 hover:underline dark:text-primary-400">{{ $row['title'] }}</a>
                </div>
                @if ($row['date'])
                    <span class="shrink-0 text-gray-500 dark:text-gray-400" title="{{ $dateLabel }}">{{ $row['date']->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</span>
                @endif
            </div>
        @empty
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $emptyText }}</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
