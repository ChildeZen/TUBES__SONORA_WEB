<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\GoogleAuthController;

Route::get('/', fn () => view('home', [
    'user' => auth()->user()?->only(['id', 'name', 'email', 'role', 'avatar']),
]))->name('home');

Route::get('/login', fn () => response()->view('auth.login')->header(
    'Cross-Origin-Opener-Policy',
    'same-origin-allow-popups',
))->name('login');

Route::get('/register', fn () => response()->view('auth.register')->header(
    'Cross-Origin-Opener-Policy',
    'same-origin-allow-popups',
))->name('register');

Route::match(['get', 'post'], '/api.php', [ApiController::class, 'handle'])->name('sonora.api');
Route::get('/catalog.php', [CatalogController::class, 'index'])->name('sonora.catalog');
Route::post('/google-auth.php', GoogleAuthController::class)->name('sonora.google-auth');
