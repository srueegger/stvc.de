<?php

use App\Http\Controllers\Preview\ArticlePreviewController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SeriesController;
use App\Http\Controllers\Site\SeriesGalleryController;
use App\Http\Controllers\Site\SeriesIndexController;
use App\Models\Page;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/vorschau/artikel/{article}', ArticlePreviewController::class)
    ->middleware('signed')
    ->name('preview.article');

Route::get('/serien', SeriesIndexController::class)->name('series.index');
Route::get('/serien/{series}', SeriesController::class)
    ->where('series', '[a-z0-9-]+')
    ->name('series.show');
Route::get('/serien/{series}/galerie', SeriesGalleryController::class)
    ->where('series', '[a-z0-9-]+')
    ->name('series.gallery');

// Muss die letzte Route bleiben: faengt alle Einzelsegment-Pfade ausser den reservierten ab.
Route::get('/{page}', PageController::class)
    ->where('page', '(?!(?:'.implode('|', Page::RESERVED_SLUGS).')$)[a-z0-9-]+')
    ->name('pages.show');
