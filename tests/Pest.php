<?php

/*
| Pest (squelette DevMeb). Les tests existants sont des classes PHPUnit : Pest les exécute tels quels.
| Les nouveaux tests peuvent s'écrire en Pest (`test()`, `it()`, `expect()`). Ceux de tests/Feature et
| tests/Browser utilisent l'application Laravel (Tests\TestCase), ceux de tests/Unit non.
| tests/Browser : tests navigateur (Chromium), lancés par `make browser`, pas par `make test`.
*/

use Pest\Browser\Api\Webpage;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Browser');

/**
 * Ouvre une page dans le navigateur, sur ordinateur ou sur mobile (jeu de données « appareils »),
 * et attend la fin des chargements : le composant de page Inertia arrive par un import
 * asynchrone, après l'événement `load` ; une vérification immédiate pourrait passer avant le rendu.
 *
 * Pas de type de retour natif : Pest renvoie à l'exécution un mandataire (AwaitableWebpage,
 * `@mixin Webpage`) qui réessaie chaque assertion jusqu'au délai, alors que ses signatures
 * annoncent Webpage. Le PHPDoc suit ces signatures (méthodes vérifiées par Larastan).
 *
 * @return Webpage
 */
function ouvrir(string $url, string $appareil)
{
    $page = $appareil === 'mobile' ? visit($url)->on()->mobile() : visit($url);

    return $page->waitForEvent('networkidle');
}

dataset('appareils', ['ordinateur', 'mobile']);
