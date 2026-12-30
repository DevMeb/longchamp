<script setup lang="ts">
// Maquette : V1Factures. Les factures annulées ont leur lien à part, pour pouvoir les retrouver.
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import LienDepot from '@/components/hotel/LienDepot.vue';
import LienFacture from '@/components/hotel/LienFacture.vue';
import Icone from '@/components/ui/Icone.vue';
import Onglets from '@/components/ui/Onglets.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { LigneDepot, LigneFacture } from '@/types/hotel';

type LigneDuMois = LigneFacture & { ancienne: boolean; a_venir: boolean };

const props = defineProps<{ mois: string; precedent: string; suivant: string; pas_payees: LigneDuMois[]; payees: LigneDuMois[]; annulees: LigneDuMois[]; depots: LigneDepot[] }>();

const onglet = ref<'pas_payees' | 'payees' | 'annulees'>('pas_payees');
const liste = computed(() => props[onglet.value].filter((f) => !f.a_venir));
// Mois en cours seulement : les loyers des premiers jours du mois suivant, déjà créés
const aVenir = computed(() => props[onglet.value].filter((f) => f.a_venir));
// Une caution n'est pas une recette : jamais mêlée aux factures
const etatDuDepot = { pas_payees: 'a_payer', payees: 'solde', annulees: 'annule' };
const depotsVisibles = computed(() => props.depots.filter((d) => d.etat === etatDuDepot[onglet.value]));
const nombreAnnulees = computed(() => props.annulees.length + props.depots.filter((d) => d.etat === 'annule').length);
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
        <p v-if="liste.length + aVenir.length === 0" class="rounded-2xl border-2 border-bordure bg-white p-5">{{ vide[onglet] }}</p>
        <ul v-if="liste.length > 0" class="flex flex-col gap-2.5">
            <li v-for="facture in liste" :key="facture.id"><LienFacture :facture="facture" /></li>
        </ul>
        <section v-if="aVenir.length > 0" aria-labelledby="a-venir" class="mt-6">
            <h2 id="a-venir" class="mb-2.5 text-xl font-bold">À venir</h2>
            <ul class="flex flex-col gap-2.5">
                <li v-for="facture in aVenir" :key="facture.id"><LienFacture :facture="facture" /></li>
            </ul>
        </section>

        <section v-if="depotsVisibles.length > 0" aria-labelledby="depots" class="mt-6">
            <h2 id="depots" class="mb-2.5 text-xl font-bold">Dépôts de garantie (cautions)</h2>
            <ul class="flex flex-col gap-2.5">
                <li v-for="depot in depotsVisibles" :key="depot.id"><LienDepot :depot="depot" /></li>
            </ul>
        </section>

        <button v-if="nombreAnnulees > 0 && onglet !== 'annulees'" type="button" class="mt-4 min-h-12 rounded-xl font-bold underline underline-offset-4" @click="onglet = 'annulees'">Voir les factures annulées ({{ nombreAnnulees }})</button>
    </HotelLayout>
</template>
