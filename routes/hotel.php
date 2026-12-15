<?php

use App\Hotel\Http\Controllers\HomeController;
use App\Hotel\Http\Controllers\RoomController;
use App\Hotel\Http\Controllers\RoomPriceController;
use Illuminate\Support\Facades\Route;

// Chargé par App\Hotel\HotelServiceProvider : préfixe /hotel, noms hotel.*, connexion et permission exigées.
Route::get('/', HomeController::class)->name('accueil');

Route::get('/chambres', [RoomController::class, 'index'])->name('chambres.index');
Route::get('/chambres/{room}', [RoomController::class, 'show'])->name('chambres.show');
Route::get('/chambres/{room}/prix', [RoomPriceController::class, 'edit'])->name('chambres.prix.edit');
Route::put('/chambres/{room}/prix', [RoomPriceController::class, 'update'])->name('chambres.prix.update');

// Onglets en attendant leurs écrans (étape 3)
Route::inertia('/factures', 'Hotel/EnPreparation', ['titre' => 'Factures'])->name('factures');
Route::inertia('/locataires', 'Hotel/EnPreparation', ['titre' => 'Locataires'])->name('locataires');
