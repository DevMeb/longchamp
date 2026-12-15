<?php

use App\Auth\Http\Controllers\LoginController;
use Illuminate\Support\Facades\Route;

// Un seul module pour l'instant ; un choix d'activité (Hôtel, Bar, Tabac) prendra cette place plus tard.
Route::get('/', fn () => redirect()->to(config('site.accueil')))->name('home');

// Ni inscription ni « mot de passe oublié » publics : Mehdi définit les comptes (php artisan compte:definir).
Route::get('/login', [LoginController::class, 'create'])->name('login');
// throttle : par machine, quel que soit l'e-mail essayé (blocage par compte : LoginRequest)
Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:30,1');
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Toute adresse inconnue : 404 passant par le groupe web (partage Inertia).
Route::fallback(fn () => abort(404));
