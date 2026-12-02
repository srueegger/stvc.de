<?php

use App\Http\Controllers\Preview\ArticlePreviewController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\PageController;
use App\Models\Page;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/vorschau/artikel/{article}', ArticlePreviewController::class)
    ->middleware('signed')
    ->name('preview.article');

// Muss die letzte Route bleiben: faengt alle Einzelsegment-Pfade ausser den reservierten ab.
Route::get('/{page}', PageController::class)
    ->where('page', '(?!(?:'.implode('|', Page::RESERVED_SLUGS).')$)[a-z0-9-]+')
    ->name('pages.show');
