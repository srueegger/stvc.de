<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Vorschau: {{ $article->title }}</title>
</head>
<body>
    <p><strong>Vorschau</strong> – Status: {{ $article->status->label() }}</p>
    <article>
        @if (filled($article->kicker))
            <p>{{ $article->kicker }}</p>
        @endif
        <h1>{{ $article->title }}</h1>
        @if (filled($article->lead))
            <p><strong>{{ $article->lead }}</strong></p>
        @endif
        {!! \App\Support\HtmlSanitizer::clean((string) $article->body) !!}
    </article>
</body>
</html>
