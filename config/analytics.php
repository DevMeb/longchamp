<?php

/*
 * Emplacement statistiques (désactivé par défaut). Prévu pour un outil auto-hébergé et sans
 * cookie (Umami ; Matomo en mode exemption CNIL) : renseigner les deux valeurs pour l'activer.
 * La politique de confidentialité affiche alors la section « mesure d'audience ».
 */
return [
    'script_url' => env('ANALYTICS_SCRIPT_URL'),
    'site_id' => env('ANALYTICS_SITE_ID'),
];
