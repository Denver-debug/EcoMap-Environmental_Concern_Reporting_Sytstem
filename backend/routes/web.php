<?php

use Illuminate\Support\Facades\Route;

// The user interface is the separate React application in /frontend.
Route::redirect('/', config('ecomap.frontend_url'))->name('home');
