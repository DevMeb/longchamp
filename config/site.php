<?php

return [
    // Nom affiché (titre des pages, expéditeur des mails)
    'name' => env('APP_NAME', 'Le Longchamp'),
    // Écran d'arrivée après la connexion : l'accueil du module Hôtel
    'accueil' => '/hotel',
    // Fuseau d'affichage et de calcul des dates (« aujourd'hui », échéances) ; la base reste en UTC
    'timezone' => 'Europe/Paris',
];
