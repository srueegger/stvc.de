<?php

use App\Http\Controllers\Preview\ArticlePreviewController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/vorschau/artikel/{article}', ArticlePreviewController::class)
    ->middleware('signed')
    ->name('preview.article');
