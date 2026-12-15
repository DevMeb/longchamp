#!/usr/bin/env node
// Contrôle des contrastes WCAG AA des couleurs de la charte (resources/css/app.css, bloc @theme).
// Sans dépendance. Code 1 si une paire échoue. Usage : node scripts/check-contrast.mjs
// Une paire par usage réel : en ajouter une quand un écran emploie une nouvelle combinaison.
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

const ROOT = new URL('..', import.meta.url).pathname;
const css = readFileSync(join(ROOT, 'resources/css/app.css'), 'utf8');

const colors = { blanc: '#FFFFFF' };
for (const [, name, hex] of css.matchAll(/--color-([a-z-]+):\s*(#[0-9A-Fa-f]{6})/g)) {
    colors[name] = hex;
}

const luminance = (hex) => {
    const c = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
        .map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
};
const ratio = (a, b) => {
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
};

// [texte, fond, minimum] — 4.5 = texte (WCAG AA), 3 = anneau de focus, bordure de champ (WCAG 1.4.11)
const PAIRS = [
    ['texte', 'fond', 4.5],
    ['texte', 'blanc', 4.5],
    ['texte-secondaire', 'fond', 4.5],
    ['texte-secondaire', 'blanc', 4.5],
    ['blanc', 'anthracite', 4.5],
    ['blanc', 'anthracite-fonce', 4.5],
    ['blanc', 'retard', 4.5],
    ['blanc', 'retard-fonce', 4.5],
    ['retard', 'fond', 4.5],
    ['retard', 'blanc', 4.5],
    ['blanc', 'caf', 4.5],
    ['caf', 'blanc', 4.5],
    ['blanc', 'ajour', 4.5],
    ['ajour', 'ajour-fond', 4.5],
    ['texte', 'attention', 4.5],
    ['texte', 'attention-fond', 4.5],
    ['info', 'info-fond', 4.5],
    ['champ', 'blanc', 3],
    ['champ', 'fond', 3],
    ['caf', 'fond', 3],
];

let failed = false;
for (const [fg, bg, min] of PAIRS) {
    if (!colors[fg] || !colors[bg]) {
        console.log(`ÉCHEC  couleur inconnue : ${!colors[fg] ? fg : bg}`);
        failed = true;
        continue;
    }
    const r = ratio(colors[fg], colors[bg]);
    const ok = r >= min;
    if (!ok) failed = true;
    console.log(`${ok ? 'OK   ' : 'ÉCHEC'}  ${fg} sur ${bg} : ${r.toFixed(2)} (min ${min})`);
}
process.exit(failed ? 1 : 0);
