<?php

// Parcours navigateur : l'accueil s'affiche, sans erreur JavaScript, et mène au contact.

it('affiche l’accueil sans erreur JavaScript', function (string $appareil) {
    ouvrir('/', $appareil)
        ->assertSeeIn('#contenu h1', config('site.name'))
        ->assertNoJavaScriptErrors();
})->with('appareils');

it('mène au formulaire de contact depuis la navigation (ordinateur)', function () {
    ouvrir('/', 'ordinateur')
        ->click('nav[aria-label="Navigation principale"] >> text=Contact')
        ->assertPathIs('/contact')
        ->assertSee('Envoyer le message');
});

it('ouvre et ferme le menu mobile, puis mène au contact', function () {
    ouvrir('/', 'mobile')
        ->assertMissing('#menu-mobile')
        ->click('[aria-controls="menu-mobile"]')
        ->assertVisible('#menu-mobile')
        ->keys('[aria-controls="menu-mobile"]', 'Escape')
        ->assertMissing('#menu-mobile')
        ->assertFocused('[aria-controls="menu-mobile"]')
        ->click('[aria-controls="menu-mobile"]')
        ->click('#menu-mobile >> text=Contact')
        ->assertPathIs('/contact');
});
