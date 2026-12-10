<?php

use App\Http\Controllers\QuotePrintController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/quotes/{quote}/versions/{version}/print/{audience}', [QuotePrintController::class, 'show'])
    ->where('audience', 'customer|internal')
    ->middleware('auth')
    ->name('quotes.versions.print');
