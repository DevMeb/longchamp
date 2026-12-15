<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\Class_\AddMockConsoleOutputFalseToConsoleTestsRector;

/*
| Rector : modernisation du code PHP et Laravel (règles choisies selon les versions de composer.json).
| `make lint` et la CI ne font que vérifier (--dry-run) : un écart fait échouer, rien n'est réécrit.
| `make fix` applique les changements en local, puis Pint ; relire le diff avant de commiter.
*/
return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withPhpSets()
    ->withComposerBased(laravel: true)
    ->withImportNames(importShortClasses: false, removeUnusedImports: true)
    ->withSkip([
        // Coupe la simulation de la console : $this->artisan() renvoie alors un entier, et
        // expectsOutputToContain() / assertExitCode() n'existent plus (CheckCompanyCommandTest rouge)
        AddMockConsoleOutputFalseToConsoleTestsRector::class,
    ]);
