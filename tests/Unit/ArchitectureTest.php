<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/*
| Règles d'architecture du squelette (CLAUDE.md : Architecture, Backend Laravel, Laravel en production).
| Elles échouent dès qu'un changement les enfreint, même si tous les autres tests passent.
*/

// Presets officiels de Pest : dump, var_dump, die, print_r, echo… (php) ; eval, md5, sha1, rand… (security)
arch('pas de fonction de débogage ni de fonction PHP déconseillée')->preset()->php();
arch('pas de fonction PHP dangereuse')->preset()->security();

// dd() et ddd() ne sont que dans le preset `laravel`, inutilisable ici (il impose App\Http\Controllers)
arch('pas de dd() ni de ddd() oubliés')
    ->expect(['dd', 'ddd'])
    ->not->toBeUsed();

// env() renvoie null une fois la configuration mise en cache (production) : config() partout ailleurs
arch('env() seulement dans config/')
    ->expect('env')
    ->not->toBeUsedIn(['App', 'Database']);

// Contrôleurs minces : la persistance, l'envoi de mails et les appels HTTP passent par les Actions et Services
arch('contrôleurs nommés *Controller')
    ->expect('App\*\Http\Controllers')
    ->toHaveSuffix('Controller');

arch('contrôleurs minces : ni base, ni mail, ni HTTP en direct')
    ->expect('App\*\Http\Controllers')
    ->not->toUse([
        DB::class,
        Mail::class,
        Http::class,
    ]);

/*
| Modules métier (app/<Module>/) : aucun ne dépend d'un autre, sauf dépendance déclarée ici.
| Nouveau module : il est pris en compte automatiquement ; s'il doit en utiliser un autre, le déclarer
| ci-dessous. Http, Models et Providers sont partagés, pas des modules.
|
| Le socle commun (Auth, Accounts…) n'utilise JAMAIS un module métier : Hôtel, puis Bar, Tabac et PMU
| doivent pouvoir être retirés ou transmis (décision « appli unique » du 15/12/2026).
*/
const DEPENDANCES_ENTRE_MODULES = [
    'Auth' => [],
    'Accounts' => [],
    'Activity' => [],
    'Money' => [],
    'Numbering' => [],
    'Alerts' => [],
    'Monitoring' => ['Settings'],
    'Settings' => [],
    'Documents' => ['Settings'],
    'Hotel' => ['Activity', 'Money', 'Numbering', 'Settings', 'Documents', 'Alerts', 'Monitoring'],
];

$modules = array_values(array_diff(
    array_map(basename(...), glob(dirname(__DIR__, 2).'/app/*', GLOB_ONLYDIR) ?: []),
    ['Http', 'Models', 'Providers'],
));

foreach ($modules as $module) {
    $autorises = DEPENDANCES_ENTRE_MODULES[$module] ?? [];
    $interdits = array_map(
        fn (string $autre): string => 'App\\'.$autre,
        array_values(array_filter($modules, fn (string $autre): bool => $autre !== $module && ! in_array($autre, $autorises, true))),
    );

    arch("module {$module} : aucune dépendance non déclarée vers un autre module")
        ->expect('App\\'.$module)
        ->not->toUse($interdits);
}
