<script setup lang="ts">
// Maquette : V1Entrer7. Le contrat s'ajoute au lot 2.
import { Link } from '@inertiajs/vue3';
import CarteEtatDesLieux from '@/components/hotel/CarteEtatDesLieux.vue';
import DocumentActions from '@/components/ui/DocumentActions.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { EtatDesLieuxLocataire } from '@/types/hotel';
import { euros } from '@/utils/argent';

defineProps<{ sejour: number; prenom: string; chambre: string | null; encaisse_cents: number | null; recu: { id: number; numero: string } | null; depot: number | null; facture: number | null; etat_des_lieux: EtatDesLieuxLocataire }>();
</script>

<template>
    <HotelLayout titre="C'est fait" formulaire>
        <div class="flex flex-col gap-4 pt-6 text-center">
            <span class="mx-auto flex size-20 items-center justify-center rounded-full bg-ajour text-white"><Icone nom="coche" :taille="44" /></span>
            <h1 class="font-titre text-titre font-bold">{{ encaisse_cents === null ? 'C\'est noté !' : `Bienvenue ${prenom} !` }}</h1>
            <p class="text-xl">{{ prenom }} est dans la chambre {{ chambre }}.<template v-if="encaisse_cents !== null">{{ ' ' }}{{ euros(encaisse_cents) }} encaissés (loyer + caution).</template></p>
            <CarteEtatDesLieux v-if="etat_des_lieux.rappeler" :sejour="sejour" :etape="etat_des_lieux.etape" />
            <DocumentActions v-if="recu" :adresse="`/hotel/paiements/${recu.id}/recu`" :fichier="`recu-${recu.numero}.pdf`" :titre="`Reçu ${recu.numero}`">Imprimer le reçu</DocumentActions>
            <LienBouton v-if="facture" :href="`/hotel/factures/${facture}/pdf/voir`" icone="facture">Facture du loyer</LienBouton>
            <LienBouton v-if="depot" :href="`/hotel/depots-de-garantie/${depot}/pdf/voir`" icone="facture">Dépôt de garantie, soldé</LienBouton>
            <LienBouton :href="`/hotel/locataires/${sejour}`" icone="locataire">Voir sa fiche</LienBouton>
            <LienBouton href="/hotel" :variante="etat_des_lieux.rappeler ? 'secondaire' : 'principal'" icone="accueil">Accueil</LienBouton>
            <Link :href="`/hotel/locataires/${sejour}/corriger`" class="flex min-h-12 items-center justify-center rounded-xl font-bold text-retard underline underline-offset-4">Je me suis trompé : corriger ou annuler</Link>
        </div>
    </HotelLayout>
</template>
