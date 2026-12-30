<script setup lang="ts">
// Demande de dépôt de garantie, dans une liste : elle ouvre directement son PDF.
import { Link } from '@inertiajs/vue3';
import { etatsDepot } from '@/components/hotel/etats';
import type { LigneDepot } from '@/types/hotel';
import { euros } from '@/utils/argent';

// parPeriode : sur la fiche d'un locataire, ni chambre ni nom
defineProps<{ depot: LigneDepot; parPeriode?: boolean }>();
</script>

<template>
    <Link :href="`/hotel/depots-de-garantie/${depot.id}/pdf/voir`" class="flex min-h-18 items-center gap-3 rounded-xl border-2 border-bordure bg-white px-3 py-2 transition-colors duration-150 hover:bg-fond">
        <span v-if="!parPeriode" class="flex min-h-12 min-w-12 flex-none items-center justify-center rounded-xl bg-texte px-1.5 text-xl font-bold text-white"><span class="sr-only">Chambre </span>{{ depot.chambre ?? '–' }}</span>
        <span class="flex min-w-0 flex-1 flex-col">
            <span class="text-xl font-bold">{{ parPeriode ? 'Dépôt de garantie' : depot.nom }}</span>
            <span class="text-petit">{{ depot.numero }}</span>
            <span class="text-petit text-texte-secondaire">{{ euros(depot.cents) }} · {{ depot.date }}</span>
        </span>
        <span class="flex-none rounded-lg px-2.5 py-1.5 text-petit font-bold" :class="etatsDepot[depot.etat].classes">{{ etatsDepot[depot.etat].texte }}</span>
    </Link>
</template>
