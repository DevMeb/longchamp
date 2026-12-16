<?php

return [
    // Nom affiché (titre des pages, expéditeur des mails)
    'name' => env('APP_NAME', 'Le Longchamp'),
    // Écran d'arrivée après la connexion : l'accueil du module Hôtel
    'accueil' => '/hotel',
    // Fuseau d'affichage et de calcul des dates (« aujourd'hui », échéances) ; la base reste en UTC
    'timezone' => 'Europe/Paris',
    // Problèmes techniques (tâche de nuit, file, sauvegarde) : e-mail à Mehdi, jamais au patron. Vide = aucun envoi
    'alertes_techniques' => env('TECH_ALERT_EMAIL'),
];
