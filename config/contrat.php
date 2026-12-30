<?php

// Contrat de location et règlement intérieur (App\Hotel\Services\ContractText).
return [
    // Faux : lecture et PDF « projet », aucune signature. Débloqué par Mehdi le 30/12/2026, durée d'un mois gardée.
    'valide' => true,

    // À changer avec le texte : dit quelle version a été signée. Un contrat signé garde le sien.
    'version' => '2026-12-30',
];
