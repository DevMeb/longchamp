<?php

use App\Monitoring\Actions\ReportFailure;
use App\Settings\Models\Establishment;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mailer\SentMessage;

use function Pest\Laravel\artisan;
use function Pest\Laravel\travel;

// Une tâche de nuit, la file ou la sauvegarde échoue : e-mail à l'adresse technique, sans donnée de l'hôtel.

uses(RefreshDatabase::class);

// Le cache en fichiers survivrait d'un test à l'autre
beforeEach(fn () => config(['site.alertes_techniques' => 'technique@example.test', 'cache.stores.file' => ['driver' => 'array', 'serialize' => false]]));

/** @return Collection<int, string> Messages partis, en clair */
function courriels(): Collection
{
    $transport = Mail::getSymfonyTransport();

    return $transport instanceof ArrayTransport
        ? $transport->messages()->map(fn (SentMessage $message): string => quoted_printable_decode($message->toString()))->values()
        : throw new LogicException('Transport « array » attendu.');
}

it('envoie un e-mail quand une tâche de nuit échoue vraiment', function (string $commande) {
    $tache = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains((string) $event->command, $commande));
    $tache->finish(app(), 1);

    expect(courriels())->toHaveCount(1)
        ->and(courriels()->first())->toContain('technique@example.test')->toContain('Problème sur Le Longchamp');
})->with(['hotel:factures', 'hotel:alertes', 'sauvegarde:verifier']);

it('n’envoie rien quand la tâche réussit', function () {
    $tache = collect(app(Schedule::class)->events())->sole(fn (Event $event): bool => str_contains((string) $event->command, 'hotel:factures'));
    $tache->finish(app(), 0);

    expect(courriels())->toBeEmpty();
});

it('fait échouer la tâche quand les factures ou les alertes plantent', function (string $commande) {
    Schema::rename('hotel_stays', 'hotel_stays_absente');
    try {
        $code = artisan($commande)->run();
    } catch (Throwable) {
        $code = 1;
    } finally {
        Schema::rename('hotel_stays_absente', 'hotel_stays');
    }

    expect($code)->not->toBe(0);
})->with(['hotel:factures', 'hotel:alertes']);

it('envoie un e-mail quand une tâche en file échoue', function () {
    try {
        dispatch(fn () => throw new RuntimeException('nom de locataire secret'));
    } catch (RuntimeException) {
    }

    expect(courriels())->toHaveCount(1)->and(courriels()->first())->toContain('file')
        ->and(str_contains((string) courriels()->first(), 'secret'))->toBeFalse();
});

it('n’envoie qu’un e-mail par heure pour la même panne', function () {
    $signaler = app(ReportFailure::class);
    $signaler->handle('panne A');
    $signaler->handle('panne A');
    $signaler->handle('panne B');
    expect(courriels())->toHaveCount(2);

    travel(61)->minutes();
    $signaler->handle('panne A');
    expect(courriels())->toHaveCount(3);
});

it('n’envoie rien sans adresse', function () {
    config(['site.alertes_techniques' => null]);
    app(ReportFailure::class)->handle('panne');
    artisan('technique:essai')->assertFailed();

    expect(courriels())->toBeEmpty();
});

it('signale une sauvegarde absente ou trop vieille', function () {
    artisan('sauvegarde:verifier')->assertFailed();
    artisan('sauvegarde:noter')->assertSuccessful();
    artisan('sauvegarde:verifier')->assertSuccessful();
    travel(27)->hours();
    artisan('sauvegarde:verifier')->assertFailed();

    expect(Establishment::current()->last_backup_at)->not->toBeNull();
});

it('prévient même si le cache est en panne', function () {
    Cache::shouldReceive('store')->andThrow(new RuntimeException('cache en panne'));
    app(ReportFailure::class)->handle('base arrêtée');
    expect(courriels())->toHaveCount(1);
});

it('réessaie un e-mail qui n’est pas parti', function () {
    Mail::shouldReceive('raw')->times(3)->andThrow(new RuntimeException('serveur de mail en panne'));
    app(ReportFailure::class)->handle('panne');
    app(ReportFailure::class)->handle('panne');
    artisan('technique:essai')->assertFailed();
});

it('prévient quand la base est injoignable, pas pour une erreur ordinaire', function () {
    report(new RuntimeException('erreur ordinaire'));
    expect(courriels())->toBeEmpty();

    report(new PDOException('SQLSTATE[HY000] [2002] Connection refused'));
    expect(courriels())->toHaveCount(1)->and(courriels()->first())->toContain('injoignable');
});
