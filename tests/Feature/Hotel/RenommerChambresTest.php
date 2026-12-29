<?php

use App\Activity\Models\ActivityEntry;
use App\Hotel\Enums\InvoiceKind;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travelTo;

uses(RefreshDatabase::class);

beforeEach(function () {
    travelTo('2027-01-12 09:00:00 UTC');
    Storage::fake('local');
    etablissementFictif();
});

/** @param  list<string>  $renommages */
function renommer(array $renommages, bool $enregistrer = true): int
{
    return Artisan::call('chambres:renommer', ['renommages' => $renommages, '--enregistrer' => $enregistrer]);
}

/** @return array{Stay, Stay} Locataires des chambres 1 et 2 */
function deuxChambresLouees(): array
{
    return [entrer(room: Room::factory()->create(['number' => '1'])), entrer(room: Room::factory()->create(['number' => '2']))];
}

it('renomme en chaîne des chambres louées, puis laisse le numéro libre à une nouvelle', function () {
    [$premier, $second] = deuxChambresLouees();

    expect(renommer(['1=RDC', '2=1']))->toBe(0)
        ->and($premier->currentOccupation()->sole()->room->number)->toBe('RDC')
        ->and($second->currentOccupation()->sole()->room->number)->toBe('1')
        ->and(ActivityEntry::where('action', 'hotel.chambre.renommee')->count())->toBe(2)
        ->and(Room::where('number', '2')->exists())->toBeFalse();

    actingAs(User::factory()->patron()->create());
    get('/hotel/chambres/RDC')->assertOk();
});

it('met le nouveau numéro sur les factures du locataire, montants et ancien PDF gardés', function () {
    [$premier] = deuxChambresLouees();
    $autre = entrer(room: Room::factory()->create(['number' => '9']));
    $avant = $premier->invoices()->sole()->print_data;

    renommer(['1=RDC', '2=1']);

    $facture = $premier->invoices()->sole();
    expect($facture->print_data)->toMatchArray(['version' => 2, 'reste' => $avant['reste'] ?? '', 'total' => $avant['total'] ?? ''])
        ->and($facture->print_data['chambre'] ?? '')->toStartWith('Chambre RDC · ')
        ->and($facture->print_data['lignes'][0]['libelle'] ?? '')->toBe('Loyer chambre RDC · du 12 janvier au 11 février 2027')
        ->and($facture->lines->sole()->label)->toStartWith('Loyer chambre RDC')
        ->and($facture->documents()->orderBy('version')->pluck('version')->all())->toBe([1, 2])
        ->and($autre->invoices()->sole()->print_data['version'] ?? null)->toBe(1);

    nuitDu('2027-02-07');
    expect($premier->invoices()->where('kind', InvoiceKind::Rent)->reorder('id', 'desc')->firstOrFail()->lines->sole()->label)->toStartWith('Loyer chambre RDC');
});

it('ne garde rien d’un contrôle à blanc', function () {
    [$premier] = deuxChambresLouees();

    expect(renommer(['1=RDC', '2=1'], enregistrer: false))->toBe(0)
        ->and(Artisan::output())->toContain('Rien n’a été enregistré')->toContain('2027-0001')
        ->and(Room::orderBy('number')->pluck('number')->all())->toBe(['1', '2'])
        ->and($premier->invoices()->sole()->print_data['version'] ?? null)->toBe(1)
        ->and($premier->invoices()->sole()->documents()->count())->toBe(1);
});

it('refuse tout si un seul renommage est impossible', function (array $renommages, string $message) {
    deuxChambresLouees();

    expect(renommer($renommages))->toBe(1)
        ->and(Artisan::output())->toContain($message)
        ->and(Room::orderBy('number')->pluck('number')->all())->toBe(['1', '2']);
})->with([
    'numéro déjà pris' => [['2=1', '1=RDC'], 'La chambre 1 existe déjà'],
    'chambre inconnue' => [['1=RDC', '7=8'], 'Chambre 7 introuvable'],
    'numéro incorrect' => [['1=1/2'], 'incorrect'],
    'forme incorrecte' => [['1'], 'ancien=nouveau'],
]);
