<?php

/*
| Rôles de l'application et leurs permissions : seule source de vérité, appliquée en base par
| `php artisan roles:synchroniser` (à chaque déploiement). Une permission par module : celle qui ouvre
| ses écrans ; des permissions plus fines s'ajouteront quand le bar aura des employés.
*/
return [
    'patron' => ['hotel.acceder'],
];
