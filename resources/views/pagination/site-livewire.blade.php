{{-- Livewire-Variante von pagination.site: gleiche Optik, Seitenwechsel ohne Neuladen (Links bleiben als href erhalten). --}}
@if ($paginator->hasPages())
    <nav aria-label="Seitennavigation" class="pagination mt-8">
        <ul>
            <li>
                @if ($paginator->onFirstPage())
                    <span class="pagination-disabled" aria-disabled="true">Zurück</span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" wire:click.prevent="previousPage('{{ $paginator->getPageName() }}')" x-on:click="document.getElementById('magazin-liste')?.scrollIntoView()">Zurück</a>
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
                                <a href="{{ $url }}" wire:key="page-{{ $page }}" wire:click.prevent="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')" x-on:click="document.getElementById('magazin-liste')?.scrollIntoView()"><span class="visually-hidden">Seite </span>{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach

            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" wire:click.prevent="nextPage('{{ $paginator->getPageName() }}')" x-on:click="document.getElementById('magazin-liste')?.scrollIntoView()">Weiter</a>
                @else
                    <span class="pagination-disabled" aria-disabled="true">Weiter</span>
                @endif
            </li>
        </ul>
    </nav>
@endif
