<?php

use App\Contact\Http\Controllers\ContactController;
use App\Legal\Http\Controllers\LegalController;
use App\Seo\Http\Controllers\SitemapController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Home')->name('home');
Route::inertia('/exemple', 'Exemple')->name('exemple');
// Titre et description de chaque page : app/Seo/Pages.php
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/mentions-legales', [LegalController::class, 'mentions'])->name('legal.mentions');
Route::get('/confidentialite', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/contact', [ContactController::class, 'create'])->name('contact.create');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,1')->name('contact.store');

// Toute adresse inconnue : 404 passant par le groupe web (partage Inertia : nom du site, pied de page).
Route::fallback(fn () => abort(404));
