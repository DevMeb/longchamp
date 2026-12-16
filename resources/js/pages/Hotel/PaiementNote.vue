<script setup lang="ts">
// Maquettes : « C'est noté ! » de V1Encaisser et V1VersementCAF
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import DocumentActions from '@/components/ui/DocumentActions.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { Paiement } from '@/types/hotel';
import { euros } from '@/utils/argent';

const props = defineProps<{ paiement: Paiement; sejour: number; nom: string; prenom: string; solde_cents: number; avance_cents: number; a_decider_cents: number }>();

const resume = computed(() =>
    props.paiement.qui === 'CAF'
        ? `La CAF a versé ${euros(props.paiement.cents)} pour ${props.nom}`
        : `${props.prenom} a payé ${euros(props.paiement.cents)} ${props.paiement.comment === 'Espèces' ? 'en espèces' : 'par virement'}.`,
);
const annulation = useForm({});
</script>

<template>
    <HotelLayout titre="Paiement" formulaire>
        <div class="flex flex-col gap-4 pt-6 text-center">
            <template v-if="paiement.annule">
                <h1 class="font-titre text-titre font-bold">Paiement annulé</h1>
                <p class="text-xl line-through">{{ resume }}</p>
            </template>
            <template v-else>
                <span class="mx-auto flex size-20 items-center justify-center rounded-full bg-ajour text-white"><Icone nom="coche" :taille="44" /></span>
                <h1 class="font-titre text-titre font-bold">C'est noté !</h1>
                <p class="text-xl">{{ resume }}</p>
                <p v-if="solde_cents > 0" class="rounded-2xl bg-attention-fond p-4 text-left">Il reste <strong>{{ euros(solde_cents) }}</strong> à payer.</p>
                <p v-if="avance_cents > 0" class="rounded-2xl bg-ajour-fond p-4 text-left text-ajour"><strong>{{ euros(avance_cents) }} d'avance</strong>, à déduire de ses prochaines factures.</p>
                <p v-if="a_decider_cents > 0" class="rounded-2xl bg-attention-fond p-4 text-left"><strong>Trop-perçu : {{ euros(a_decider_cents) }}</strong>. Sur sa fiche, choisissez de le garder pour la suite ou de le rendre.</p>

                <DocumentActions v-if="paiement.recu" :adresse="`/hotel/paiements/${paiement.id}/recu`" :fichier="`recu-${paiement.recu}.pdf`" :titre="`Reçu ${paiement.recu}`">Imprimer le reçu espèces</DocumentActions>
            </template>
            <LienBouton :href="`/hotel/locataires/${sejour}`" icone="locataire">Voir sa fiche</LienBouton>
            <LienBouton href="/hotel" variante="principal" icone="accueil">Retour à l'accueil</LienBouton>
            <button v-if="!paiement.annule" type="button" :disabled="annulation.processing" class="min-h-12 rounded-xl font-bold text-retard underline underline-offset-4" @click="annulation.post(`/hotel/paiements/${paiement.id}/annuler`)">Je me suis trompé : annuler</button>
        </div>
    </HotelLayout>
</template>
