#!/usr/bin/env node
// Contrôle des contrastes WCAG AA des couleurs du thème (resources/css/app.css, bloc @theme).
// Sans dépendance. Code 1 si une paire échoue. Usage : node scripts/check-contrast.mjs
// À ADAPTER quand l'identité du client remplace le thème neutre : garder une paire par usage réel.
import { readFileSync } from 'node:fs';
import { join } from 'node:path';

const ROOT = new URL('..', import.meta.url).pathname;
const css = readFileSync(join(ROOT, 'resources/css/app.css'), 'utf8');

const colors = { blanc: '#FFFFFF' };
for (const [, name, hex] of css.matchAll(/--color-([a-z]+-\d+):\s*(#[0-9A-Fa-f]{6})/g)) {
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
    ['neutre-900', 'blanc', 4.5],
    ['neutre-700', 'blanc', 4.5],
    ['neutre-700', 'neutre-50', 4.5],
    ['blanc', 'primary-600', 4.5],
    ['blanc', 'primary-700', 4.5],
    ['primary-700', 'blanc', 4.5],
    ['blanc', 'neutre-900', 4.5],
    ['primary-600', 'blanc', 3],
    ['neutre-500', 'blanc', 3],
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
