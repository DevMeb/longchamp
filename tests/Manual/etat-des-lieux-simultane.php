<?php

// Prouve sur MySQL que deux « Terminer » envoyés en même temps ne font qu'un seul état des lieux : le second
// attend le verrou, puis voit que c'est terminé. Hors suite automatique : il faut de vrais processus parallèles.
// À relancer après un changement d'Inspection::locked(). Base jetable « db-test », jamais celle de dev :
//   docker compose -f docker-compose.dev.yml --profile test up -d --wait db-test
//   docker compose -f docker-compose.dev.yml run --rm --no-deps -e DB_CONNECTION=mysql -e DB_HOST=db-test \
//     -e DB_DATABASE=longchamp_test -e DB_USERNAME=root -e DB_PASSWORD=test -e QUEUE_CONNECTION=database \
//     app php tests/Manual/etat-des-lieux-simultane.php
//   docker compose -f docker-compose.dev.yml --profile test rm -sf db-test

use App\Activity\Models\ActivityEntry;
use App\Hotel\Actions\CheckIn;
use App\Hotel\Actions\FinishInspection;
use App\Hotel\Actions\StartInspection;
use App\Hotel\Actions\UpdateInspection;
use App\Hotel\Enums\CafStatus;
use App\Hotel\Enums\InspectionMode;
use App\Hotel\Enums\PaymentMethod;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\Person;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Services\HotelCalendar;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if ($app->isProduction() || config('database.default') !== 'mysql' || config('database.connections.mysql.host') !== 'db-test' || DB::getDatabaseName() !== 'longchamp_test') {
    exit("Base jetable db-test seulement (voir l'en-tête).\n");
}

if (($argv[1] ?? '') === 'enfant') {
    $inspection = Inspection::sole();
    $app->make(FinishInspection::class)->handle($inspection, InspectionMode::Refused, $inspection->fingerprint(), reason: $argv[2]);
    exit(0);
}

Artisan::call('migrate:fresh', ['--force' => true]);
$stay = $app->make(CheckIn::class)->handle(Room::factory()->create(), Person::factory()->create(), 1, 45_000, HotelCalendar::today(), CafStatus::None, 30_000, 45_000, PaymentMethod::Cash);
$app->make(UpdateInspection::class)->handedOver($app->make(StartInspection::class)->handle($stay), 1);

// Le séjour est verrouillé ici : les deux envois attendent ensemble, puis partent l'un derrière l'autre
$enfants = [];
DB::transaction(function () use ($stay, &$enfants, &$sorties): void {
    Stay::query()->lockForUpdate()->findOrFail($stay->id);
    foreach (['A', 'B'] as $motif) {
        $enfants[$motif] = proc_open([PHP_BINARY, __FILE__, 'enfant', $motif], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $sorties[$motif]);
    }
    sleep(4);
});
$erreurs = 0;
foreach ($enfants as $motif => $enfant) {
    $messages = stream_get_contents($sorties[$motif][1]).stream_get_contents($sorties[$motif][2]);
    if (proc_close($enfant) !== 0) {
        $erreurs++;
        fwrite(STDERR, substr($messages, 0, 600)."\n");
    }
}

$fois = ActivityEntry::where('action', 'hotel.etat_lieux.termine')->count();
$ok = $erreurs === 0 && $fois === 1;
echo ($ok ? 'OK' : 'ÉCHEC')." : terminé {$fois} fois pour 2 envois simultanés, processus en erreur {$erreurs}\n";
exit($ok ? 0 : 1);
