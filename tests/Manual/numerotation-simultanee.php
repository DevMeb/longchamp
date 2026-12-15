<?php

// Prouve sur MySQL que deux pièces créées en même temps n'ont ni le même numéro, ni de trou, ni de
// blocage mutuel (plan de tests, n° 33). Hors suite automatique : il faut de vrais processus parallèles.
// Usage, `make dev` lancé (base de développement, suite « essai » effacée à la fin) :
//   docker compose -f docker-compose.dev.yml exec -T app php tests/Manual/numerotation-simultanee.php

use App\Numbering\Actions\TakeNextNumber;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

const PROCESSUS = 8;
const PIECES = 25;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if ($app->isProduction()) {
    exit("Jamais en production.\n");
}

if (($argv[1] ?? '') === 'enfant') {
    for ($i = 0; $i < PIECES; $i++) {
        echo DB::transaction(fn (): string => $app->make(TakeNextNumber::class)->handle('essai', 2099))."\n";
    }
    exit(0);
}

$effacer = fn () => DB::table('number_sequences')->where('type', 'essai')->delete();
$effacer();

$enfants = [];
for ($i = 0; $i < PROCESSUS; $i++) {
    $enfants[] = proc_open([PHP_BINARY, __FILE__, 'enfant'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sorties[$i]);
}
$numeros = [];
$erreurs = 0;
foreach ($enfants as $i => $enfant) {
    $numeros = [...$numeros, ...array_filter(explode("\n", (string) stream_get_contents($sorties[$i][1])), fn (string $l): bool => str_starts_with($l, '2099-'))];
    $messages = (string) stream_get_contents($sorties[$i][2]);
    if (proc_close($enfant) !== 0) {
        $erreurs++;
        fwrite(STDERR, substr($messages, 0, 400)."\n");
    }
}
$dernier = (int) DB::table('number_sequences')->where('type', 'essai')->value('last_number');
$effacer();

$attendu = PROCESSUS * PIECES;
$ok = $erreurs === 0 && count(array_unique($numeros)) === $attendu && $dernier === $attendu;
echo ($ok ? 'OK' : 'ÉCHEC').' : '.count($numeros).' numéros, '.count(array_unique($numeros))." différents, dernier {$dernier}, processus en erreur {$erreurs}\n";
exit($ok ? 0 : 1);
