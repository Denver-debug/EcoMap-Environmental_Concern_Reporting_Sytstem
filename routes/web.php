<?php

use App\Http\Controllers\Auth\GoogleController;
use Illuminate\Support\Facades\Route;

// The user interface is the separate React application in /frontend.
Route::redirect('/', config('ecomap.frontend_url'))->name('home');

// "Continue with Google": full-page redirects with a web session. In
// development the frontend proxies /oauth here, so the session cookie is
// set on the frontend's host.
Route::middleware('throttle:oauth')->prefix('oauth/google')->name('oauth.google.')->group(function () {
    Route::get('/redirect', [GoogleController::class, 'redirect'])->name('redirect');
    Route::get('/callback', [GoogleController::class, 'callback'])->name('callback');
});
