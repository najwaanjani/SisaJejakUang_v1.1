<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return view('landing');
})->name('landing');

Route::get('/app', function () {
    return Inertia::render('FoundationReady', [
        'appName' => config('app.name', 'SisaJejakUang'),
    ]);
})->name('app.foundation');
