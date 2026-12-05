<?php

use App\Models\Episode;
use App\Models\Redirect;
use App\Routing\ContentUrl;
use Illuminate\Support\Facades\File;

it('follows every redirect and reports the final status', function () {
    $published = Episode::factory()->published(now()->subDay()->toDateTimeString())->create();
    $draft = Episode::factory()->draft()->create();

    Redirect::factory()->create(['from_path' => '/voyager/episoden/veroeffentlicht.php', 'to_url' => ContentUrl::for($published)]);
    Redirect::factory()->create(['from_path' => '/voyager/episoden/entwurf.php', 'to_url' => ContentUrl::for($draft)]);
    // Unbekannter Pfad unter einem Präfix der neuen Seite bleibt 404 (ein Segment wie
    // "/gibt-es-nicht" ginge nach Ruling P26 per 302 auf die Startseite).
    Redirect::factory()->create(['from_path' => '/artikel/weg.php', 'to_url' => '/serien/gibt-es-nicht']);

    $report = storage_path('app/testing/redirect-check-'.uniqid().'.json');

    $this->artisan('stvc:check-redirects', ['--report' => $report])
        ->expectsOutputToContain('404')
        ->assertExitCode(1);

    $data = json_decode(File::get($report), true);
    File::delete($report);

    expect($data['counts']['200'])->toBe(2)
        ->and($data['counts']['404'])->toBe(1)
        ->and($data['total'])->toBe(3)
        ->and($data['problems'])->toBe([[
            'from_path' => '/artikel/weg.php',
            'status' => 404,
            'chain' => [['url' => '/artikel/weg.php', 'status' => 301], ['url' => '/serien/gibt-es-nicht', 'status' => 404]],
        ]])
        ->and((int) Redirect::query()->sum('hits'))->toBe(0);
});

it('exits successfully when every redirect ends on a page', function () {
    $published = Episode::factory()->published(now()->subDay()->toDateTimeString())->create();
    Redirect::factory()->create(['from_path' => '/voyager/episoden/x.php', 'to_url' => ContentUrl::for($published)]);
    Redirect::factory()->create(['from_path' => '/forum/index.php', 'to_url' => 'https://alt.example.org/forum/', 'status_code' => 302]);

    $report = storage_path('app/testing/redirect-check-'.uniqid().'.json');

    $this->artisan('stvc:check-redirects', ['--report' => $report])->assertExitCode(0);

    $data = json_decode(File::get($report), true);
    File::delete($report);

    expect($data['counts']['200'])->toBe(1)
        ->and($data['counts']['3xx extern'])->toBe(1);
});

it('limits the number of checked redirects', function () {
    Redirect::factory()->count(3)->create(['to_url' => '/serien/gibt-es-nicht']);

    $report = storage_path('app/testing/redirect-check-'.uniqid().'.json');

    $this->artisan('stvc:check-redirects', ['--limit' => 2, '--report' => $report])->assertExitCode(1);

    $data = json_decode(File::get($report), true);
    File::delete($report);

    expect($data['total'])->toBe(2)->and($data['counts']['404'])->toBe(2);
});
