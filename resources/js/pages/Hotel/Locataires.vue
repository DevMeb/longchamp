<script setup lang="ts">
// Maquette : V1Locataires
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { etatLocataire } from '@/components/hotel/etats';
import Onglets from '@/components/ui/Onglets.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { LigneLocataire } from '@/types/hotel';

const props = defineProps<{ presents: LigneLocataire[]; reserves: LigneLocataire[]; partis: LigneLocataire[] }>();

const onglet = ref<'presents' | 'reserves' | 'partis'>(usePage().url.includes('partis=1') ? 'partis' : 'presents');
const recherche = ref('');

// Sans accents ni majuscules : « fatou » trouve « Fatoú »
const simple = (texte: string) => texte.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
// Nom ou prénom, dans n'importe quel ordre : « lea mar » trouve « MARTIN Léa »
const liste = computed(() => {
    const mots = simple(recherche.value).split(/\s+/).filter(Boolean);

    return props[onglet.value].filter((l) => mots.every((mot) => simple(l.nom).split(/[\s-]+/).some((partie) => partie.startsWith(mot))));
});
</script>

<template>
    <HotelLayout titre="Locataires">
        <h1 class="font-titre text-titre font-bold">Locataires</h1>
        <input v-model="recherche" type="search" aria-label="Chercher un nom" placeholder="Chercher un nom" class="my-4 min-h-15 w-full rounded-xl border-2 border-champ bg-white px-4 text-xl">
        <Onglets v-model="onglet" nom="Locataires" :onglets="[{ valeur: 'presents', texte: 'Présents', nombre: presents.length }, ...(reserves.length > 0 ? [{ valeur: 'reserves' as const, texte: 'Réservés', nombre: reserves.length }] : []), { valeur: 'partis', texte: 'Partis', nombre: partis.length }]" />

        <p v-if="liste.length === 0" class="mt-4 rounded-2xl border-2 border-bordure bg-white p-5">{{ recherche ? 'Personne à ce nom dans cette liste.' : 'Personne pour l’instant.' }}</p>
        <ul v-else class="mt-4 flex flex-col gap-2.5">
            <li v-for="locataire in liste" :key="locataire.id">
                <Link :href="`/hotel/locataires/${locataire.id}`" class="flex min-h-18 items-center gap-3 rounded-xl border-2 border-bordure bg-white px-3 py-2 transition-colors duration-150 hover:bg-fond">
                    <span class="flex min-h-12 min-w-12 flex-none items-center justify-center rounded-xl px-1.5 text-xl font-bold text-white" :class="locataire.parti ? 'bg-texte-secondaire' : 'bg-texte'">{{ locataire.parti ? '–' : locataire.chambre }}</span>
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span class="text-xl font-bold wrap-anywhere">{{ locataire.nom }}</span>
                        <span class="text-petit text-texte-secondaire">{{ locataire.detail }}</span>
                    </span>
                    <span class="max-w-2/5 flex-none rounded-lg px-2.5 py-1.5 text-center text-petit font-bold" :class="etatLocataire(locataire).classes">{{ etatLocataire(locataire).texte }}</span>
                </Link>
            </li>
        </ul>
    </HotelLayout>
</template>
