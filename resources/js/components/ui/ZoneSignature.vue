<script setup lang="ts">
// Signature au doigt, à la souris ou au stylet. Les traits sont gardés en proportion de la largeur : ils sont
// redessinés quand le téléphone tourne.
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps<{ nom: string }>();
const emit = defineEmits<{ change: [vide: boolean] }>();

interface Point { x: number; y: number }

/** Hauteur de la zone, pour une largeur de 1 (classe aspect-[5/2]) */
const HAUTEUR = 0.4;
/** Image envoyée au serveur (StoreSignature : 1600 × 800 au plus) */
const LARGEUR_IMAGE = 1200;
/** Plus court que 10 % de la largeur : un doigt posé, pas une signature */
const LONGUEUR_MINIMUM = 0.1;

const toile = ref<HTMLCanvasElement | null>(null);
let traits: Point[][] = [];
let enCours: Point[] | null = null;
let observateur: ResizeObserver | undefined;

function point(evenement: PointerEvent): Point {
    const cadre = (evenement.currentTarget as HTMLCanvasElement).getBoundingClientRect();

    return { x: (evenement.clientX - cadre.left) / cadre.width, y: (evenement.clientY - cadre.top) / cadre.width };
}

function tracer(dessin: CanvasRenderingContext2D, largeur: number): void {
    dessin.strokeStyle = '#111111';
    dessin.lineWidth = Math.max(2, largeur * 0.006);
    dessin.lineCap = 'round';
    dessin.lineJoin = 'round';
    for (const [premier, ...suite] of traits) {
        if (!premier) continue;
        dessin.beginPath();
        dessin.moveTo(premier.x * largeur, premier.y * largeur);
        suite.forEach((p) => dessin.lineTo(p.x * largeur, p.y * largeur));
        dessin.stroke();
    }
}

function redessiner(): void {
    const canvas = toile.value;
    const dessin = canvas?.getContext('2d');
    if (!canvas || !dessin) return;
    const densite = window.devicePixelRatio || 1;
    const largeur = canvas.getBoundingClientRect().width * densite;
    // Changer la taille efface le dessin : seulement si elle a vraiment changé
    if (canvas.width !== Math.round(largeur)) {
        canvas.width = Math.round(largeur);
        canvas.height = Math.round(largeur * HAUTEUR);
    }
    dessin.clearRect(0, 0, canvas.width, canvas.height);
    tracer(dessin, largeur);
}

function estVide(): boolean {
    const longueur = traits.reduce((total, trait) => total + trait.reduce((somme, p, i) => {
        const avant = trait[i - 1];

        return avant ? somme + Math.hypot(p.x - avant.x, p.y - avant.y) : somme;
    }, 0), 0);

    return longueur < LONGUEUR_MINIMUM;
}

function commencer(evenement: PointerEvent): void {
    if (enCours !== null || evenement.button !== 0) return;
    (evenement.currentTarget as HTMLCanvasElement).setPointerCapture?.(evenement.pointerId);
    enCours = [point(evenement)];
    traits.push(enCours);
}

function continuer(evenement: PointerEvent): void {
    if (enCours === null) return;
    enCours.push(point(evenement));
    redessiner();
}

function finir(): void {
    if (enCours === null) return;
    enCours = null;
    emit('change', estVide());
}

function effacer(): void {
    traits = [];
    enCours = null;
    redessiner();
    emit('change', true);
}

/** Signature en PNG sur fond blanc, ou null si rien n'est signé. */
async function image(): Promise<Blob | null> {
    if (estVide()) return null;
    const copie = document.createElement('canvas');
    copie.width = LARGEUR_IMAGE;
    copie.height = LARGEUR_IMAGE * HAUTEUR;
    const dessin = copie.getContext('2d');
    if (!dessin) return null;
    dessin.fillStyle = '#FFFFFF';
    dessin.fillRect(0, 0, copie.width, copie.height);
    tracer(dessin, LARGEUR_IMAGE);

    return new Promise((resoudre) => { copie.toBlob(resoudre, 'image/png'); });
}

onMounted(() => {
    observateur = new ResizeObserver(redessiner);
    if (toile.value) observateur.observe(toile.value);
    redessiner();
});
onBeforeUnmount(() => observateur?.disconnect());

defineExpose({ effacer, image });
</script>

<template>
    <!-- touch-none : le doigt signe, il ne fait pas défiler la page -->
    <canvas
        ref="toile"
        role="img"
        :aria-label="`Zone de signature de ${nom}`"
        class="block aspect-[5/2] w-full touch-none rounded-xl border-2 border-dashed border-champ bg-white select-none"
        @pointerdown="commencer"
        @pointermove="continuer"
        @pointerup="finir"
        @pointercancel="finir"
    ></canvas>
</template>
