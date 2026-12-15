<?php

use function Pest\Laravel\get;

it('a un manifeste installable aux couleurs de la charte', function () {
    $manifeste = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

    expect($manifeste)->toMatchArray([
        'name' => 'Le Longchamp',
        'lang' => 'fr',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'theme_color' => '#2B2B2B',
        'background_color' => '#F4F4F4',
    ]);

    foreach ($manifeste['icons'] as $icone) {
        [$largeur, $hauteur] = getimagesize(public_path($icone['src'])) ?: [0, 0];
        expect("{$largeur}x{$hauteur}")->toBe($icone['sizes']);
    }
    expect(array_column($manifeste['icons'], 'sizes'))->toContain('192x192', '512x512')
        ->and(array_column($manifeste['icons'], 'purpose'))->toContain('maskable');
});

it('annonce le manifeste et l’icône, et interdit l’indexation', function () {
    get('/login')->assertOk()
        ->assertSeeHtml('rel="manifest"')
        ->assertSeeHtml('rel="apple-touch-icon"')
        ->assertSeeHtml('name="robots" content="noindex, nofollow"');

    expect(file_get_contents(public_path('robots.txt')))->toContain("Disallow: /\n");
});

it('a un service worker qui ne garde ni page ni donnée en cache', function () {
    $serviceWorker = (string) file_get_contents(public_path('sw.js'));

    // Seuls les fichiers de la page « hors ligne » sont mis en cache, à l'installation
    expect($serviceWorker)->toContain('/hors-ligne.html')->and($serviceWorker)->not->toContain('.put(')
        ->and(public_path('hors-ligne.html'))->toBeFile();
});
