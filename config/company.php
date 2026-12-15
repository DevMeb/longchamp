<?php

/*
 * Informations légales de l'entreprise (mentions légales, confidentialité, pied de page).
 * Les champs listés dans App\Legal\Console\CheckCompanyCommand::REQUIRED sont contrôlés
 * à chaque déploiement (`php artisan company:check`).
 */
return [
    // Éditeur en nom propre, sans SIRET : company:check n'exige alors ni forme juridique, ni SIRET, ni RCS, ni capital.
    'individual_publisher' => filter_var(env('COMPANY_INDIVIDUAL_PUBLISHER', false), FILTER_VALIDATE_BOOLEAN),
    'name' => env('COMPANY_NAME'),
    'legal_form' => env('COMPANY_LEGAL_FORM'),
    'capital' => env('COMPANY_CAPITAL'),
    'address' => env('COMPANY_ADDRESS'),
    'siret' => env('COMPANY_SIRET'),
    'rcs' => env('COMPANY_RCS'),
    'vat' => env('COMPANY_VAT'),
    'publication_director' => env('COMPANY_PUBLICATION_DIRECTOR'),
    'email' => env('COMPANY_EMAIL'),
    'phone' => env('COMPANY_PHONE'),

    // Hébergeur : VPS IONOS. Les trois champs sont obligatoires (LCEN). À vérifier sur les mentions
    // légales d'IONOS au moment de la mise en ligne (une partie de l'activité a été cédée à
    // IONOS Cloud France SAS en 2026 ; le téléphone par défaut vient d'une source non officielle).
    'host' => [
        'name' => env('COMPANY_HOST_NAME', 'IONOS SARL'),
        'address' => env('COMPANY_HOST_ADDRESS', '7 place de la Gare, BP 70109, 57200 Sarreguemines Cedex'),
        'phone' => env('COMPANY_HOST_PHONE', '09 70 80 89 11'),
    ],
];
