<?php

use App\Documents\Actions\StorePhoto;
use App\Documents\Actions\StoreSignature;
use App\Documents\Models\Document;
use App\Documents\UnreadableImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// Images reçues d'un téléphone : toujours redessinées, jamais gardées telles quelles.

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('local'));

/** PNG de la taille demandée, avec un trait noir ($trait) ou vide, sur fond transparent ou blanc. */
function pngSignature(int $largeur = 600, int $hauteur = 200, bool $trait = true, bool $fondBlanc = false): string
{
    $image = imagecreatetruecolor(max(1, $largeur), max(1, $hauteur));
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 255, 255, 255, $fondBlanc ? 0 : 127));
    if ($trait) {
        imagefilledrectangle($image, 50, 100, 349, 103, (int) imagecolorallocate($image, 17, 17, 17));
    }
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

it('redessine une photo à 2000 px au plus, sans données cachées', function () {
    $photo = substr_replace((string) UploadedFile::fake()->image('mur.jpg', 3000, 2000)->get(), "\xFF\xFE\x00\x0EGPS-SECRET12", 2, 0);

    $document = app(StorePhoto::class)->handle(User::factory()->create(), 'essai', 'photos', $photo);

    expect($document->path)->toStartWith('photos/')->toEndWith('.jpg')
        ->and($document->contents())->not->toContain('GPS-SECRET')
        ->and(getimagesizefromstring($document->contents())[0] ?? null)->toBe(2000);
});

it('n’enregistre rien pour un fichier illisible', function () {
    $sujet = User::factory()->create();

    expect(fn () => app(StorePhoto::class)->handle($sujet, 'essai', 'photos', '<?php echo 1;'))->toThrow(UnreadableImage::class)
        ->and(Document::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('refuse une signature vide, trop grande ou illisible', function (string $contenu) {
    expect(fn () => app(StoreSignature::class)->handle($contenu))->toThrow(UnreadableImage::class)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'transparente' => fn () => pngSignature(trait: false),
    'toute blanche' => fn () => pngSignature(trait: false, fondBlanc: true),
    'trop large' => fn () => pngSignature(largeur: 1601),
    'trop haute' => fn () => pngSignature(hauteur: 801),
    'pas un PNG' => fn () => (string) UploadedFile::fake()->image('s.jpg', 600, 200)->get(),
    'pas une image' => '<?php echo 1;',
]);

it('garde une signature tracée, sur fond blanc', function () {
    ['path' => $chemin, 'sha256' => $empreinte] = app(StoreSignature::class)->handle(pngSignature());

    $contenu = (string) Storage::disk('local')->get($chemin);
    $image = imagecreatefromstring($contenu);
    expect($chemin)->toStartWith('signatures/')->toEndWith('.png')
        ->and($empreinte)->toBe(hash('sha256', $contenu))
        ->and(getimagesizefromstring($contenu)['mime'] ?? null)->toBe('image/png')
        ->and($image === false ? null : imagecolorsforindex($image, (int) imagecolorat($image, 5, 5)))->toBe(['red' => 255, 'green' => 255, 'blue' => 255, 'alpha' => 0]);
});
