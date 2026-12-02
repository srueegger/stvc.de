{{-- Seitennavigation der öffentlichen Seite (Paginator::defaultView), mit ->onEachSide(1) kurz. --}}
@if ($paginator->hasPages())
    <nav aria-label="Seitennavigation" class="pagination mt-8">
        <ul>
            <li>
                @if ($paginator->onFirstPage())
                    <span class="pagination-disabled" aria-disabled="true">Zurück</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev">Zurück</a>
                @endif
            </li>

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="pagination-gap" aria-hidden="true">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page"><span class="visually-hidden">Seite </span>{{ $page }}</span>
                            @else
                                <a href="{{ $url }}"><span class="visually-hidden">Seite </span>{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next">Weiter</a>
                @else
                    <span class="pagination-disabled" aria-disabled="true">Weiter</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
