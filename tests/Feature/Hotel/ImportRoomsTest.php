<?php

use App\Activity\Models\ActivityEntry;
use App\Hotel\Models\Room;
use App\Hotel\Models\Stay;
use App\Hotel\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;

uses(RefreshDatabase::class);

/** @return array{int, string} Code de sortie et texte affiché */
function saisirChambres(string $csv, bool $enregistrer = true, bool $retirer = false): array
{
    $fichier = (string) tempnam(sys_get_temp_dir(), 'chambres');
    file_put_contents($fichier, $csv);

    try {
        return [Artisan::call('chambres:saisir', ['fichier' => $fichier, '--enregistrer' => $enregistrer, '--retirer-absentes' => $retirer]), Artisan::output()];
    } finally {
        unlink($fichier);
    }
}

const ENTETE = "numero;zone;equipement;prix_seul;prix_deux\n";

it('contrôle sans rien enregistrer par défaut', function () {
    [$code, $texte] = saisirChambres(ENTETE.'1;rdc;wc;450;530', enregistrer: false);

    expect($code)->toBe(0)->and($texte)->toContain('Rien n’a été enregistré')->and(Room::count())->toBe(0);
});

it('enregistre les chambres d’un fichier de tableur (BOM, fins de ligne Windows, ligne vide)', function () {
    [$code] = saisirChambres("\u{FEFF}numero;zone;equipement;prix_seul;prix_deux\r\n1;RDC;wc;450;530\r\n5;prive;partage;380,50;\r\n;;;;\r\n");

    expect($code)->toBe(0)->and(Room::count())->toBe(2)->and(Zone::orderBy('position')->pluck('name')->all())
        ->toBe(['Rez-de-chaussée', '1er étage', 'Privé', '2e étage']);

    $cinq = Room::where('number', '5')->sole();
    expect($cinq->zone->name)->toBe('Privé')
        ->and($cinq->shared_kitchen_wc)->toBeTrue()
        ->and($cinq->private_wc)->toBeFalse()
        ->and($cinq->price_single_cents)->toBe(38_050)
        ->and($cinq->price_double_cents)->toBeNull();
});

it('refuse tout le fichier à la moindre erreur, en disant où elle est', function (string $ligne, string $message) {
    [$code, $texte] = saisirChambres(ENTETE."1;rdc;wc;450;530\n".$ligne);

    expect($code)->toBe(1)->and($texte)->toContain('Ligne 3')->and($texte)->toContain($message)->and(Room::count())->toBe(0);
})->with([
    'zone inconnue' => ['2;3e;wc;450;530', 'zone « 3e » inconnue'],
    'équipement inconnu' => ['2;1er;jacuzzi;450;530', 'équipement « jacuzzi » inconnu'],
    'prix illisible' => ['2;1er;wc;cher;530', 'prix seul « cher » illisible'],
    'virgule oubliée' => ['2;1er;wc;45050;530', 'trop élevé'],
    'numéro en double' => ['1;1er;wc;450;530', 'présent deux fois'],
    'numéro avec barre oblique' => ['1/2;1er;wc;450;530', 'vide ou incorrect'],
    'colonne manquante' => ['2;1er;wc;450', '5 colonnes attendues'],
]);

it('refuse un fichier sans la bonne première ligne', function () {
    expect(saisirChambres('1;rdc;wc;450;530')[0])->toBe(1)->and(Room::count())->toBe(0);
});

it('corrige une chambre jamais louée, sans doublon', function () {
    saisirChambres(ENTETE.'1;rdc;aucun;450;530');
    saisirChambres(ENTETE.'1;1er;wc;460;530');

    $room = Room::sole();
    expect($room->zone->name)->toBe('1er étage')->and($room->private_wc)->toBeTrue()->and($room->price_single_cents)->toBe(46_000);
});

it('refuse de modifier une chambre qui a déjà eu un locataire', function () {
    saisirChambres(ENTETE.'1;rdc;aucun;450;530');
    Stay::factory()->inRoom(Room::sole(), 45_000, '2026-01-01', '2026-06-30')->create();

    [$code, $texte] = saisirChambres(ENTETE.'1;1er;wc;460;530');

    expect($code)->toBe(1)->and($texte)->toContain('déjà louée')->and(Room::sole()->price_single_cents)->toBe(45_000);
});

it('signale une chambre saisie par erreur et la retire seulement si on le demande', function () {
    saisirChambres(ENTETE."1;rdc;wc;450;530\n51;2e;wc;450;530");
    $bon = ENTETE."1;rdc;wc;450;530\n15;2e;wc;450;530";

    [, $texte] = saisirChambres($bon);
    expect($texte)->toContain('absentes du fichier : 51')->and(Room::count())->toBe(3);

    saisirChambres($bon, retirer: true);
    expect(Room::orderBy('id')->pluck('number')->all())->toBe(['1', '15'])
        ->and(ActivityEntry::where('action', 'hotel.chambre.retrait')->sole()->before['number'] ?? null)->toBe('51');
});

it('ne retire jamais une chambre qui a eu un locataire', function () {
    saisirChambres(ENTETE.'51;2e;wc;450;530');
    Stay::factory()->inRoom(Room::sole(), 45_000, '2026-01-01', '2026-06-30')->create();

    [$code] = saisirChambres(ENTETE.'1;rdc;wc;450;530', retirer: true);

    expect($code)->toBe(0)->and(Room::count())->toBe(2);
});

it('annonce ce qui change et ne note dans le journal que les vrais changements', function () {
    saisirChambres(ENTETE."1;rdc;wc;450;530\n2;1er;wc;400;480");
    ActivityEntry::query()->delete();
    Room::where('number', '2')->update(['price_single_cents' => 42_000]);

    [, $texte] = saisirChambres(ENTETE."1;rdc;wc;450;530\n2;1er;wc;400;480");

    expect($texte)->toContain('inchangée')->and($texte)->toContain('remplace l’ancienne saisie')
        ->and(ActivityEntry::sole()->before['price_single_cents'] ?? null)->toBe(42_000);
});

it('explique un fichier mal encodé', function () {
    [$code, $texte] = saisirChambres(ENTETE.mb_convert_encoding('1;privé;wc;450;530', 'Windows-1252', 'UTF-8'));

    expect($code)->toBe(1)->and($texte)->toContain('CSV UTF-8');
});
