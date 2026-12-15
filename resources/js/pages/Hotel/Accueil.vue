<script setup lang="ts">
// Maquette : V1Accueil. À l'étape 3 s'ajoutent Encaisser, Faire entrer, « On attend de l'argent » et,
// sur chaque chambre, « À jour » ou « Doit X € » à la place de « Occupée ».
import { Link } from '@inertiajs/vue3';
import EtagesRepliables from '@/components/hotel/EtagesRepliables.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { Zone } from '@/types/hotel';

defineProps<{ aujourdhui: string; zones: Zone[] }>();

function resume(zone: Zone): string {
    const total = zone.chambres.length;
    const libres = zone.chambres.filter((chambre) => chambre.occupant === null).length;

    return `${total} ${total > 1 ? 'chambres' : 'chambre'}${libres > 0 ? ` · ${libres} ${libres > 1 ? 'libres' : 'libre'}` : ''}`;
}
</script>

<template>
    <HotelLayout titre="Accueil">
        <h1 class="font-titre text-titre font-bold">Bonjour</h1>
        <p class="text-xl text-texte-secondaire">{{ aujourdhui }}</p>

        <h2 class="mb-2.5 mt-6 text-2xl font-bold">Les chambres</h2>
        <EtagesRepliables ecran="accueil" :zones="zones" :resume="resume">
            <template #chambre="{ chambre }">
                <span class="min-w-0 flex-1 text-xl font-bold wrap-anywhere">{{ chambre.occupant?.nom ?? 'Chambre libre' }}</span>
                <span class="flex-none rounded-lg px-2.5 py-1.5 text-petit font-bold" :class="chambre.occupant ? 'bg-ajour-fond text-ajour' : 'bg-attention text-texte'">{{ chambre.occupant ? 'Occupée' : 'Libre' }}</span>
            </template>
        </EtagesRepliables>

        <Link href="/logout" method="post" as="button" class="mt-8 min-h-12 rounded-xl font-bold underline underline-offset-4">Se déconnecter</Link>
    </HotelLayout>
</template>
