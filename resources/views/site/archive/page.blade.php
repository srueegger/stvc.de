@php
    use App\Routing\ContentUrl;
    use App\Support\MediaUrls;
    use App\View\AttachmentType;
    use Illuminate\Support\Number;
@endphp
<x-layouts.site :meta="$meta">
    <article class="flex max-w-3xl flex-col gap-8">
        <header class="flex flex-col gap-2">
            <h1 class="m-0 text-4xl nav:text-5xl">{{ $page->title }}</h1>
            <p class="m-0"><a href="{{ ContentUrl::for($section) }}">Zurück zu {{ $section->title }}</a></p>
        </header>

        <x-rich-text :html="$page->body" />

        @if ($attachments->isNotEmpty())
            <section class="flex flex-col gap-4" aria-labelledby="archive-attachments">
                <x-section-heading id="archive-attachments" :level="2">Downloads</x-section-heading>
                <ul class="m-0 flex list-none flex-col gap-3 p-0">
                    @foreach ($attachments as $file)
                        <li data-test="archive-attachment">
                            <a href="{{ MediaUrls::original($file) }}" class="underline" download="{{ $file->file_name }}">{{ $file->file_name }}</a>
                            <span class="text-sm text-muted">({{ AttachmentType::label($file) }}, {{ Number::fileSize((int) $file->size, 1) }})</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($galleryImages->isNotEmpty())
            <section class="flex flex-col gap-4" aria-labelledby="archive-gallery">
                <x-section-heading id="archive-gallery" :level="2">Bilder</x-section-heading>
                <ul class="m-0 grid list-none gap-6 p-0 sm:grid-cols-2">
                    @foreach ($galleryImages as $image)
                        @php($caption = $image->getCustomProperty('caption'))
                        <li>
                            <figure class="m-0 flex flex-col gap-2">
                                <a href="{{ MediaUrls::original($image) }}" class="block overflow-hidden rounded bg-raised [&_img]:h-auto [&_img]:w-full">
                                    <x-media.image :media="$image" :alt="$page->title" sizes="(min-width: 760px) 24rem, 100vw" />
                                </a>
                                @if (is_string($caption) && trim($caption) !== '')
                                    <figcaption class="text-sm text-muted">{{ trim($caption) }}</figcaption>
                                @endif
                            </figure>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </article>
</x-layouts.site>
