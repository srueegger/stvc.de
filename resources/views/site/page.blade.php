<x-layouts.site :meta="$meta">
    <article class="flex max-w-3xl flex-col gap-6">
        <h1 class="m-0 text-4xl nav:text-5xl">{{ $page->title }}</h1>
        <x-rich-text :html="$page->body" />
    </article>
</x-layouts.site>
