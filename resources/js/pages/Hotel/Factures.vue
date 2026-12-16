<script setup lang="ts">
// Maquette : V1Factures. Les factures annulées ont leur lien à part, pour pouvoir les retrouver.
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import LienFacture from '@/components/hotel/LienFacture.vue';
import Icone from '@/components/ui/Icone.vue';
import Onglets from '@/components/ui/Onglets.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { LigneFacture } from '@/types/hotel';

const props = defineProps<{ mois: string; precedent: string; suivant: string; pas_payees: (LigneFacture & { ancienne: boolean })[]; payees: LigneFacture[]; annulees: LigneFacture[] }>();

const onglet = ref<'pas_payees' | 'payees' | 'annulees'>('pas_payees');
const liste = computed(() => props[onglet.value]);
const vide = { pas_payees: 'Tout est payé.', payees: 'Aucune facture payée ce mois-ci.', annulees: 'Aucune facture annulée.' };
</script>

<template>
    <HotelLayout titre="Factures">
        <h1 class="font-titre text-titre font-bold">Factures</h1>
        <nav aria-label="Mois" class="my-4 flex items-center justify-between gap-2">
            <Link :href="`/hotel/factures?mois=${precedent}`" class="flex size-14 items-center justify-center rounded-2xl border-2 border-texte bg-white" aria-label="Mois précédent"><Icone nom="retour" /></Link>
            <span class="text-xl font-bold">{{ mois }}</span>
            <Link :href="`/hotel/factures?mois=${suivant}`" class="flex size-14 items-center justify-center rounded-2xl border-2 border-texte bg-white" aria-label="Mois suivant"><Icone nom="suite" /></Link>
        </nav>

        <Onglets
            :model-value="onglet === 'payees' ? 'payees' : 'pas_payees'"
            nom="Filtrer les factures"
            :onglets="[{ valeur: 'pas_payees', texte: 'Pas payées', nombre: pas_payees.length }, { valeur: 'payees', texte: 'Payées', nombre: payees.length }]"
            @update:model-value="onglet = $event"
        />

        <p class="my-4 flex gap-2.5 rounded-2xl bg-info-fond px-4 py-3 text-petit text-info"><Icone nom="info" :taille="24" /><span>Les factures se créent toutes seules, quelques jours avant la date de paiement. Le loyer se paie d'avance.</span></p>

        <h2 v-if="onglet === 'annulees'" class="mb-2.5 text-xl font-bold">Factures annulées</h2>
        <p v-if="liste.length === 0" class="rounded-2xl border-2 border-bordure bg-white p-5">{{ vide[onglet] }}</p>
        <ul v-else class="flex flex-col gap-2.5">
            <li v-for="facture in liste" :key="facture.id"><LienFacture :facture="facture" /></li>
        </ul>

        <button v-if="annulees.length > 0 && onglet !== 'annulees'" type="button" class="mt-4 min-h-12 rounded-xl font-bold underline underline-offset-4" @click="onglet = 'annulees'">Voir les factures annulées ({{ annulees.length }})</button>
    </HotelLayout>
</template>
