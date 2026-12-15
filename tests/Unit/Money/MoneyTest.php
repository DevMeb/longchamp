<?php

use App\Money\Money;

it('lit un montant tapé au clavier, en centimes', function (string $texte, int $cents) {
    expect(Money::parse($texte))->toBe($cents);
})->with([
    ['450', 45_000],
    ['450,5', 45_050],
    ['450.05', 45_005],
    [' 1 250,00 € ', 125_000],
    ["1\u{202F}250 €", 125_000],
    ['100,10', 10_010],
    ['0', 0],
]);

it('refuse un montant illisible au lieu de deviner', function (string $texte) {
    expect(Money::parse($texte))->toBeNull();
})->with(['', 'abc', '-5', '1.250', '4,505', '12,', '1e3', '450 euros', '12€50', '4 50', '1 25', '€450', '99999999999']);

it('affiche les centimes seulement quand il y en a', function (int $cents, string $attendu) {
    expect(preg_replace('/\s/u', ' ', Money::format($cents)))->toBe($attendu);
})->with([
    [45_000, '450 €'],
    [45_050, '450,50 €'],
    [125_000, '1 250 €'],
]);
