<script setup lang="ts">
// Maquette : V1SituationCAF
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ChampDate from '@/components/hotel/ChampDate.vue';
import { optionsCaf } from '@/components/hotel/optionsCaf';
import Button from '@/components/ui/Button.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { SituationCaf } from '@/types/hotel';
import { euros, saisie } from '@/utils/argent';

const props = defineProps<{ sejour: number; nom: string; prenom: string; caf: SituationCaf; caf_habituel_cents: number | null; dette: { total_cents: number; caf_cents: number } | null; prochaine: { texte: string } }>();

const actuelle: SituationCaf = props.caf === 'paid_to_tenant' ? 'none' : props.caf;
const form = useForm({ caf: actuelle as SituationCaf | null, montant: saisie(props.caf_habituel_cents), solde_caf: saisie(props.dette?.caf_cents ?? null), date: '' });
// Dette d'avant l'appli d'un seul versement CAF : même erreur, même correction, tant que le patron n'écrit pas un autre montant
let suit = props.dette !== null && props.dette.caf_cents === props.caf_habituel_cents;
watch(() => form.montant, (montant) => { if (suit) form.solde_caf = montant; }, { flush: 'sync' });
watch(() => form.solde_caf, (part) => { if (part !== form.montant) suit = false; }, { flush: 'sync' });
// Changer seulement le montant ne demande pas de date : il vaut tout de suite
const change = computed(() => form.caf !== actuelle);
const adresse = `/hotel/locataires/${props.sejour}`;
</script>

<template>
    <HotelLayout titre="Sa situation CAF" formulaire>
        <LienRetour :href="adresse">{{ nom }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Sa situation CAF</h1>

        <form class="mt-5 flex flex-col gap-6" novalidate @submit.prevent="form.put(`${adresse}/caf`)">
            <Choix v-model="form.caf" legende="Et la CAF ?" cacher-legende :options="optionsCaf(prenom)" :error="form.errors.caf" />
            <div v-if="form.caf === 'paid_to_hotel'" class="flex flex-col gap-3">
                <ChampMontant v-model="form.montant" label="La CAF verse d'habitude" name="montant" :error="form.errors.montant" />
                <p class="flex gap-2.5 rounded-2xl bg-info-fond px-4 py-3.5 text-info"><Icone nom="info" :taille="24" /><span>C'est ce que l'appli attend pour chaque mois pas encore versé. Au prochain versement noté, elle prendra le vrai montant. Vous ne savez pas ? Laissez vide.</span></p>
                <template v-if="dette">
                    <ChampMontant v-model="form.solde_caf" :label="`Sur les ${euros(dette.total_cents)} dus avant l'appli, combien doit venir de la CAF ?`" name="solde_caf" :error="form.errors.solde_caf" />
                    <p class="text-petit text-texte-secondaire">0 si la CAF a tout versé. L'appli attendra cette part de la CAF, pas de {{ prenom }}.</p>
                </template>
            </div>
            <ChampDate v-if="change" v-model="form.date" legende="Depuis quand ?" :propose="`Prochaine facture · ${prochaine.texte}`" :error="form.errors.date" />
            <p class="text-petit text-texte-secondaire">Ses factures pas encore payées seront mises à jour toutes seules, avec le même numéro.</p>
            <Button type="submit" size="lg" :loading="form.processing"><template #icone><Icone nom="coche" /></template>Enregistrer</Button>
        </form>
    </HotelLayout>
</template>
