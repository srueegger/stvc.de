{{-- Filament-Editor nur auf Seiten mit Editor: Farbvariablen, forum-editor.css (Phase-1-Tokens) und die
     Skripte für Editor und Dialoge (ohne Panel-Schrift, Tabellen und Benachrichtigungen). --}}
@push('head')
    @filamentStyles(['filament/support'])
    @vite('resources/css/forum-editor.css')
    @filamentScripts(['filament/support', 'filament/actions', 'filament/schemas'])
@endpush
