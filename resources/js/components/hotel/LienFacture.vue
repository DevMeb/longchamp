<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { etatsFacture } from '@/components/hotel/etats';
import type { LigneFacture } from '@/types/hotel';
import { euros } from '@/utils/argent';

// parPeriode : sur la fiche d'un locataire, le mois remplace son nom
const props = defineProps<{ facture: LigneFacture; parPeriode?: boolean }>();

const detail = computed(() => {
    const f = props.facture;
    if (f.etat === 'payee' || f.etat === 'annulee') {
        return props.parPeriode ? `${euros(f.total_cents)} · ${f.periode ?? f.echeance}` : euros(f.total_cents);
    }
    if (f.reste_cents < f.total_cents) {
        return `Reste ${euros(f.reste_cents)}${f.caf_cents > 0 ? ` · la CAF a versé ${euros(f.caf_cents)}` : ''}`;
    }

    return `${euros(f.reste_cents)} · ${f.etat === 'retard' ? 'depuis le' : 'le'} ${f.echeance}`;
});
</script>

<template>
    <Link :href="`/hotel/factures/${facture.id}`" class="flex min-h-18 items-center gap-3 rounded-xl border-2 border-bordure bg-white px-3 py-2 transition-colors duration-150 hover:bg-fond">
        <span v-if="!parPeriode" class="flex min-h-12 min-w-12 flex-none items-center justify-center rounded-xl bg-texte px-1.5 text-xl font-bold text-white"><span class="sr-only">Chambre </span>{{ facture.chambre ?? '–' }}</span>
        <span class="flex min-w-0 flex-1 flex-col">
            <span class="text-xl font-bold">{{ parPeriode ? facture.titre : facture.nom }}</span>
            <span v-if="!parPeriode" class="text-petit">{{ facture.sorte }}</span>
            <span class="text-petit text-texte-secondaire">{{ detail }}</span>
        </span>
        <span class="flex-none rounded-lg px-2.5 py-1.5 text-petit font-bold" :class="etatsFacture[facture.etat].classes">{{ etatsFacture[facture.etat].texte }}</span>
    </Link>
</template>
