<x-filament-widgets::widget>
    <x-filament::section heading="Letzte Änderungen">
        @forelse ($entries as $entry)
            <div class="flex items-center justify-between gap-4 py-2 text-sm">
                <div class="min-w-0">
                    @if ($entry['subject_type'])
                        <span class="text-gray-500 dark:text-gray-400">{{ $entry['subject_type'] }}</span>
                    @endif
                    <span class="font-medium">{{ $entry['subject_title'] ?? '(gelöscht)' }}</span>
                    <span>{{ $entry['action'] }}</span>
                    <span class="text-gray-500 dark:text-gray-400">von {{ $entry['causer'] }}</span>
                </div>
                <span class="shrink-0 text-gray-500 dark:text-gray-400">{{ $entry['at']?->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</span>
            </div>
        @empty
            <p class="text-sm text-gray-500 dark:text-gray-400">Noch keine Änderungen.</p>
        @endforelse
    </x-filament::section>
</x-filament-widgets::widget>
