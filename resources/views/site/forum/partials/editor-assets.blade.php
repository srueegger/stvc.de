{{-- Filament-Editor und -Dialoge nur auf Seiten mit Editor oder Moderation: Farbvariablen, forum-editor.css (Phase-1-Tokens) und die
     Skripte für Editor und Dialoge (ohne Panel-Schrift, Tabellen und Benachrichtigungen). --}}
@pushOnce('head')
    @filamentStyles(['filament/support'])
    @vite('resources/css/forum-editor.css')
    @filamentScripts(['filament/support', 'filament/actions', 'filament/schemas'])
@endPushOnce
