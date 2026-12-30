<?php

// Contrat de location et règlement intérieur (App\Hotel\Services\ContractText).
return [
    // Passe à true quand Mehdi a validé le texte, relu par l'ADIL. Avant : lecture et PDF « projet », aucune signature.
    'valide' => false,

    // À changer avec le texte : dit quelle version a été signée. Un contrat signé garde le sien.
    'version' => '2026-12-30',
];
