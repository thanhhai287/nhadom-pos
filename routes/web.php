<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

Route::get('/manifest.webmanifest', 'PwaManifestController@show')
    ->name('pwa.manifest');

Route::get('/', function () {
    return view('auth.login');
})->middleware('guest');

Auth::routes(['register' => false]);

Route::group(['middleware' => 'auth'], function () {
    Route::get('/home', 'HomeController@index')
        ->name('home');

    Route::get('/dashboard/chart-data', 'HomeController@chartData')
        ->name('dashboard.chart-data');
});

