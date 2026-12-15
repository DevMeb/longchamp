<?php

use App\Hotel\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

// Chargé par App\Hotel\HotelServiceProvider : préfixe /hotel, noms hotel.*, connexion et permission exigées.
Route::get('/', HomeController::class)->name('accueil');

// Onglets de la barre du bas, en attendant leurs écrans (lot 1 : Chambres à l'étape 2, les autres à l'étape 3)
Route::inertia('/factures', 'Hotel/EnPreparation', ['titre' => 'Factures'])->name('factures');
Route::inertia('/locataires', 'Hotel/EnPreparation', ['titre' => 'Locataires'])->name('locataires');
Route::inertia('/chambres', 'Hotel/EnPreparation', ['titre' => 'Chambres'])->name('chambres');
