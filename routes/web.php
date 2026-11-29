<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return 'Minimates Base Project';
})->name('home');