<script setup lang="ts">
// Maquette : V1Entrer7. Le contrat s'ajoute au lot 2.
import DocumentActions from '@/components/ui/DocumentActions.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import { euros } from '@/utils/argent';

defineProps<{ sejour: number; prenom: string; chambre: string | null; encaisse_cents: number | null; recu: { id: number; numero: string } | null }>();
</script>

<template>
    <HotelLayout titre="C'est fait" formulaire>
        <div class="flex flex-col gap-4 pt-6 text-center">
            <span class="mx-auto flex size-20 items-center justify-center rounded-full bg-ajour text-white"><Icone nom="coche" :taille="44" /></span>
            <h1 class="font-titre text-titre font-bold">{{ encaisse_cents === null ? 'C\'est noté !' : `Bienvenue ${prenom} !` }}</h1>
            <p class="text-xl">{{ prenom }} est dans la chambre {{ chambre }}.<template v-if="encaisse_cents !== null"> {{ euros(encaisse_cents) }} encaissés (loyer + caution).</template></p>
            <DocumentActions v-if="recu" :adresse="`/hotel/paiements/${recu.id}/recu`" :fichier="`recu-${recu.numero}.pdf`" :titre="`Reçu ${recu.numero}`">Imprimer le reçu</DocumentActions>
            <LienBouton :href="`/hotel/locataires/${sejour}`" icone="locataire">Voir sa fiche</LienBouton>
            <LienBouton href="/hotel" variante="principal" icone="accueil">Accueil</LienBouton>
        </div>
    </HotelLayout>
</template>
