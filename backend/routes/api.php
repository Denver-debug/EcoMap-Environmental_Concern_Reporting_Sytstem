<?php

use App\Http\Controllers\Api\Auth\CurrentUserController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Auth\SessionController;
use App\Http\Controllers\Api\ConcernCategoryController;
use App\Http\Controllers\Api\MunicipalityController;
use App\Http\Controllers\Api\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['status' => 'ok'])->name('api.health');

/*
|--------------------------------------------------------------------------
| Public endpoints
|--------------------------------------------------------------------------
*/

Route::middleware('throttle:api')->group(function () {
    Route::get('/municipalities', [MunicipalityController::class, 'index'])->name('api.municipalities.index');
    Route::get('/municipalities/{municipality}/barangays', [MunicipalityController::class, 'barangays'])->name('api.municipalities.barangays');
    Route::get('/categories', [ConcernCategoryController::class, 'index'])->name('api.categories.index');
});

Route::prefix('auth')->name('api.auth.')->group(function () {
    Route::post('/register', RegisterController::class)->middleware('throttle:register')->name('register');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login');
    Route::post('/logout', [SessionController::class, 'destroy'])->middleware('auth:sanctum')->name('logout');
});

/*
|--------------------------------------------------------------------------
| Authenticated endpoints
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
    Route::get('/auth/me', [CurrentUserController::class, 'show'])->name('api.auth.me');

    Route::patch('/profile', [ProfileController::class, 'update'])->name('api.profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('api.profile.password');
});
