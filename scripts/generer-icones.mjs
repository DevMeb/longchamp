#!/usr/bin/env node
// Génère les icônes de l'application depuis la charte (carré rouge « L » en Oswald 700,
// ~/DevMeb/docs/specs/hotel-charte/icone-appli-L.svg). À relancer seulement si l'icône change,
// puis incrémenter ?v= dans resources/views/app.blade.php. Usage (image des tests navigateur) :
//   docker compose -f docker-compose.dev.yml run --rm --no-deps -T navigateur node scripts/generer-icones.mjs
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { chromium } from 'playwright';

const police = readFileSync('node_modules/@fontsource/oswald/files/oswald-latin-700-normal.woff2').toString('base64');

// rayon : 112 = coins de la charte ; 0 = carré plein, quand le téléphone découpe lui-même la forme.
// lettre : plus petite sur l'icône masquable, pour rester dans la zone sûre (cercle de 80 %).
const svg = ({ rayon, lettre }) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" width="100%" height="100%">
  <rect width="512" height="512" rx="${rayon}" fill="#D7192A"/>
  <text x="256" y="${256 + lettre * 0.405}" text-anchor="middle" font-family="Oswald" font-weight="700" font-size="${lettre}" fill="#FFFFFF">L</text>
</svg>`;

const ICONES = [
    { fichier: 'public/icones/icone-192.png', taille: 192, rayon: 112, lettre: 320 },
    { fichier: 'public/icones/icone-512.png', taille: 512, rayon: 112, lettre: 320 },
    { fichier: 'public/icones/icone-masquable-512.png', taille: 512, rayon: 0, lettre: 260 },
    { fichier: 'public/icones/apple-touch-icon.png', taille: 180, rayon: 0, lettre: 320 },
    { fichier: 'public/favicon.ico', taille: 32, rayon: 112, lettre: 380 },
];

// Conteneur .ico d'une seule image PNG
function ico(png, taille) {
    const entete = Buffer.alloc(22);
    entete.writeUInt16LE(1, 2);
    entete.writeUInt16LE(1, 4);
    entete.writeUInt8(taille, 6);
    entete.writeUInt8(taille, 7);
    entete.writeUInt16LE(1, 10);
    entete.writeUInt16LE(32, 12);
    entete.writeUInt32LE(png.length, 14);
    entete.writeUInt32LE(22, 18);
    return Buffer.concat([entete, png]);
}

mkdirSync('public/icones', { recursive: true });
const navigateur = await chromium.launch();
for (const { fichier, taille, ...dessin } of ICONES) {
    const page = await navigateur.newPage({ viewport: { width: taille, height: taille } });
    await page.setContent(`<style>@font-face{font-family:Oswald;font-weight:700;src:url(data:font/woff2;base64,${police})}body{margin:0}svg{display:block}</style>${svg(dessin)}`);
    await page.evaluate(() => document.fonts.load('700 100px Oswald'));
    const png = await page.screenshot({ omitBackground: true });
    writeFileSync(fichier, fichier.endsWith('.ico') ? ico(png, taille) : png);
    await page.close();
}
await navigateur.close();
console.log(`${ICONES.length} icônes générées.`);
