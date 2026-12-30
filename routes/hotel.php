<?php

use App\Hotel\Http\Controllers\AlertController;
use App\Hotel\Http\Controllers\ChangeStayController;
use App\Hotel\Http\Controllers\CheckInController;
use App\Hotel\Http\Controllers\CheckOutController;
use App\Hotel\Http\Controllers\ContractController;
use App\Hotel\Http\Controllers\CorrectTenantController;
use App\Hotel\Http\Controllers\DocumentController;
use App\Hotel\Http\Controllers\DocumentPreviewController;
use App\Hotel\Http\Controllers\ExtraInvoiceController;
use App\Hotel\Http\Controllers\GuardianController;
use App\Hotel\Http\Controllers\HomeController;
use App\Hotel\Http\Controllers\InspectionController;
use App\Hotel\Http\Controllers\InspectionPhotoController;
use App\Hotel\Http\Controllers\InvoiceController;
use App\Hotel\Http\Controllers\OverpaymentController;
use App\Hotel\Http\Controllers\PaymentController;
use App\Hotel\Http\Controllers\ReservationController;
use App\Hotel\Http\Controllers\ResidenceCertificateController;
use App\Hotel\Http\Controllers\RoomController;
use App\Hotel\Http\Controllers\RoomPriceController;
use App\Hotel\Http\Controllers\TenantController;
use Illuminate\Support\Facades\Route;

// Chargé par App\Hotel\HotelServiceProvider : préfixe /hotel, noms hotel.*, connexion et permission exigées.
Route::get('/', HomeController::class)->name('accueil');

Route::get('/alertes', [AlertController::class, 'index'])->name('alertes.index');
Route::post('/alertes/lues', [AlertController::class, 'readAll'])->name('alertes.lues');
Route::post('/alertes/{alert}/ouvrir', [AlertController::class, 'open'])->whereUuid('alert')->name('alertes.ouvrir');

Route::get('/chambres', [RoomController::class, 'index'])->name('chambres.index');
Route::get('/chambres/{room}', [RoomController::class, 'show'])->name('chambres.show');
Route::get('/chambres/{room}/prix', [RoomPriceController::class, 'edit'])->name('chambres.prix.edit');
Route::put('/chambres/{room}/prix', [RoomPriceController::class, 'update'])->name('chambres.prix.update');

Route::get('/entrer', [CheckInController::class, 'create'])->name('entrer.create');
Route::post('/entrer', [CheckInController::class, 'store'])->name('entrer.store');
Route::get('/entrer/{stay}/termine', [CheckInController::class, 'done'])->name('entrer.termine');

Route::get('/reserver', [CheckInController::class, 'create'])->name('reserver.create');
Route::post('/reserver', [CheckInController::class, 'store'])->name('reserver.store');

Route::get('/encaisser', [PaymentController::class, 'create'])->name('encaisser');
Route::get('/caf', [PaymentController::class, 'createCaf'])->name('caf');
Route::get('/paiements/{payment}', [PaymentController::class, 'show'])->name('paiements.show');
Route::post('/paiements/{payment}/annuler', [PaymentController::class, 'cancel'])->name('paiements.annuler');
Route::get('/paiements/{payment}/recu', [DocumentController::class, 'receipt'])->name('paiements.recu');
Route::get('/paiements/{payment}/recu/voir', [DocumentPreviewController::class, 'receipt'])->name('paiements.recu.voir');
Route::post('/remboursements/{refund}/annuler', [OverpaymentController::class, 'cancelRefund'])->name('remboursements.annuler');

Route::get('/reglement/pdf', [DocumentController::class, 'rules'])->name('reglement.pdf');
Route::get('/reglement/pdf/voir', [DocumentPreviewController::class, 'rules'])->name('reglement.pdf.voir');

Route::prefix('contrats/{contract}')->name('contrats.')->group(function () {
    Route::get('/pdf', [DocumentController::class, 'contract'])->name('pdf');
    Route::get('/pdf/voir', [DocumentPreviewController::class, 'contract'])->name('pdf.voir');
    Route::post('/papier', [ContractController::class, 'page'])->name('papier');
    Route::get('/photos/{document}', [DocumentController::class, 'contractPage'])->name('photo');
    Route::get('/photos/{document}/voir', [DocumentPreviewController::class, 'contractPage'])->name('photo.voir');
    Route::post('/refaire', [ContractController::class, 'redo'])->name('refaire');
});

Route::get('/depots-de-garantie/{deposit}/pdf', [DocumentController::class, 'deposit'])->name('depots.pdf');
Route::get('/depots-de-garantie/{deposit}/pdf/voir', [DocumentPreviewController::class, 'deposit'])->name('depots.pdf.voir');

Route::get('/factures', [InvoiceController::class, 'index'])->name('factures.index');
Route::get('/factures/{invoice}', [InvoiceController::class, 'show'])->name('factures.show');
Route::put('/factures/{invoice}', [InvoiceController::class, 'update'])->name('factures.update');
Route::post('/factures/{invoice}/annuler', [InvoiceController::class, 'cancel'])->name('factures.annuler');
Route::post('/factures/{invoice}/refaire', [InvoiceController::class, 'redo'])->name('factures.refaire');
Route::get('/factures/{invoice}/pdf', [DocumentController::class, 'invoice'])->name('factures.pdf');
Route::get('/factures/{invoice}/pdf/voir', [DocumentPreviewController::class, 'invoice'])->name('factures.pdf.voir');

Route::post('/locataires/{stay}/etat-des-lieux', [InspectionController::class, 'store'])->name('etat_lieux.store');
Route::post('/locataires/{stay}/etat-des-lieux/sortie', [InspectionController::class, 'storeExit'])->name('etat_lieux.sortie');
Route::prefix('etats-des-lieux/{inspection}')->name('etat_lieux.')->group(function () {
    Route::get('/', [InspectionController::class, 'show'])->name('show');
    Route::put('/', [InspectionController::class, 'update'])->name('update');
    Route::put('/elements/{item}', [InspectionController::class, 'updateItem'])->scopeBindings()->name('element');
    Route::post('/elements/{item}/photos', [InspectionPhotoController::class, 'store'])->scopeBindings()->name('photos.store');
    Route::get('/photos/{document}', [DocumentController::class, 'inspectionPhoto'])->name('photos.show');
    Route::get('/photos/{document}/voir', [DocumentPreviewController::class, 'inspectionPhoto'])->name('photos.voir');
    Route::delete('/photos/{document}', [InspectionPhotoController::class, 'destroy'])->name('photos.destroy');
    Route::get('/pdf', [DocumentController::class, 'inspection'])->name('pdf');
    Route::get('/pdf/voir', [DocumentPreviewController::class, 'inspection'])->name('pdf.voir');
    Route::post('/terminer', [InspectionController::class, 'finish'])->name('terminer');
    Route::post('/papier', [InspectionController::class, 'page'])->name('papier');
    Route::post('/refaire', [InspectionController::class, 'redo'])->name('refaire');
});

Route::prefix('locataires')->name('locataires.')->group(function () {
    Route::get('/', [TenantController::class, 'index'])->name('index');
    Route::get('/{stay}', [TenantController::class, 'show'])->name('show');
    Route::get('/{stay}/identite', [DocumentController::class, 'identity'])->name('identite');
    Route::get('/{stay}/identite/voir', [DocumentPreviewController::class, 'identity'])->name('identite.voir');
    Route::post('/{stay}/reservation/caution', [ReservationController::class, 'receiveDeposit'])->name('reservation.caution');
    Route::post('/{stay}/reservation/caution/annuler', [ReservationController::class, 'undoDeposit'])->name('reservation.caution.annuler');
    Route::post('/{stay}/reservation/entrer', [ReservationController::class, 'enter'])->name('reservation.entrer');
    Route::post('/{stay}/reservation/annuler', [ReservationController::class, 'cancel'])->name('reservation.annuler');
    Route::get('/{stay}/facture-divers', [ExtraInvoiceController::class, 'create'])->name('divers.create');
    Route::post('/{stay}/facture-divers', [ExtraInvoiceController::class, 'store'])->name('divers.store');
    Route::get('/{stay}/contrat', [ContractController::class, 'show'])->name('contrat');
    Route::post('/{stay}/contrat', [ContractController::class, 'store'])->name('contrat.signer');
    Route::get('/{stay}/contrat/projet', [DocumentController::class, 'contractDraft'])->name('contrat.projet');
    Route::get('/{stay}/contrat/projet/voir', [DocumentPreviewController::class, 'contractDraft'])->name('contrat.projet.voir');
    Route::get('/{stay}/attestation', [ResidenceCertificateController::class, 'create'])->name('attestations.create');
    Route::post('/{stay}/attestation', [ResidenceCertificateController::class, 'store'])->name('attestations.store');
    Route::get('/{stay}/attestations/{document}', [DocumentController::class, 'certificate'])->name('attestations.pdf');
    Route::get('/{stay}/attestations/{document}/voir', [DocumentPreviewController::class, 'certificate'])->name('attestations.voir');
    Route::post('/{stay}/paiements', [PaymentController::class, 'store'])->name('paiements.store');
    Route::post('/{stay}/trop-percu', [OverpaymentController::class, 'store'])->name('trop_percu');
    Route::get('/{stay}/sortir', [CheckOutController::class, 'create'])->name('sortir.create');
    Route::post('/{stay}/sortir', [CheckOutController::class, 'store'])->name('sortir.store');
    Route::get('/{stay}/sortir/termine', [CheckOutController::class, 'done'])->name('sortir.termine');
    Route::post('/{stay}/depart/annuler', [CheckOutController::class, 'cancelPlan'])->name('depart.annuler');
    Route::post('/{stay}/sortie/annuler', [CheckOutController::class, 'reopen'])->name('sortie.annuler');
    Route::post('/{stay}/caution', [CheckOutController::class, 'settleDeposit'])->name('caution');
    Route::post('/{stay}/caution/annuler', [CheckOutController::class, 'cancelDepositSettlement'])->name('caution.annuler');
    Route::get('/{stay}/corriger', [CorrectTenantController::class, 'edit'])->name('corriger.edit');
    Route::put('/{stay}/corriger', [CorrectTenantController::class, 'update'])->name('corriger.update');
    Route::post('/{stay}/entree/annuler', [CorrectTenantController::class, 'cancel'])->name('entree.annuler');
    Route::get('/{stay}/tuteur', [GuardianController::class, 'edit'])->name('tuteur.edit');
    Route::put('/{stay}/tuteur', [GuardianController::class, 'update'])->name('tuteur.update');
    Route::get('/{stay}/{quoi}', [ChangeStayController::class, 'edit'])->whereIn('quoi', ['loyer', 'chambre', 'caf'])->name('modifier');
    Route::put('/{stay}/loyer', [ChangeStayController::class, 'rent'])->name('loyer.update');
    Route::put('/{stay}/chambre', [ChangeStayController::class, 'room'])->name('chambre.update');
    Route::put('/{stay}/caf', [ChangeStayController::class, 'caf'])->name('caf.update');
});
