<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Our test route: visiting /hello shows the "hello" view.
Route::get('/hello', function () {
    return view('hello', ['name' => 'Sunshine']);
});