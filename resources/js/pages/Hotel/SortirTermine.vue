<script setup lang="ts">
// Maquette : V1Sortir4
import { useForm } from '@inertiajs/vue3';
import CarteSortie from '@/components/hotel/CarteSortie.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { SortieEtatDesLieux } from '@/types/hotel';
import { euros } from '@/utils/argent';

defineProps<{ sejour: number; prenom: string; chambre: string | null; a_rendre_cents: number; doit_cents: number; etat_des_lieux: SortieEtatDesLieux | null; caution: { choix: string | null; rendue_cents: number | null; gardee_cents: number | null } | null }>();
const annulation = useForm({});
</script>

<template>
    <HotelLayout titre="Sortie faite" formulaire>
        <div class="flex flex-col gap-4 pt-6 text-center">
            <span class="mx-auto flex size-20 items-center justify-center rounded-full bg-ajour text-white"><Icone nom="coche" :taille="44" /></span>
            <h1 class="font-titre text-titre font-bold">Sortie enregistrée</h1>
            <p class="text-xl">{{ prenom }} n'est plus dans l'hôtel. La chambre {{ chambre }} est libre.</p>
            <p v-if="caution && caution.choix === null" class="rounded-2xl bg-attention-fond p-4 text-left">La caution reste à régler. Une alerte vous le rappellera.</p>
            <p v-else-if="caution && (caution.rendue_cents ?? 0) > 0" class="rounded-2xl bg-attention-fond p-4 text-left">Caution à rendre à {{ prenom }} : <strong>{{ euros(caution.rendue_cents ?? 0) }}</strong>.</p>
            <p v-if="doit_cents > 0" class="rounded-2xl bg-retard p-4 text-left text-white">{{ prenom }} doit encore <strong>{{ euros(doit_cents) }}</strong><template v-if="(caution?.gardee_cents ?? 0) > 0">, caution déjà déduite</template>.</p>
            <CarteSortie v-if="etat_des_lieux && etat_des_lieux.etape !== 'fait'" :sejour="sejour" :sortie="etat_des_lieux" />
            <p v-if="a_rendre_cents > 0" class="rounded-2xl bg-attention-fond p-4 text-left">{{ prenom }} a aussi payé <strong>{{ euros(a_rendre_cents) }}</strong> en trop : à rendre depuis sa fiche.</p>
            <LienBouton :href="`/hotel/locataires/${sejour}`" icone="locataire">Voir sa fiche</LienBouton>
            <LienBouton href="/hotel" variante="principal" icone="accueil">Accueil</LienBouton>
            <button type="button" :disabled="annulation.processing" class="min-h-12 rounded-xl font-bold text-retard underline underline-offset-4" @click="annulation.post(`/hotel/locataires/${sejour}/sortie/annuler`)">Je me suis trompé : annuler la sortie</button>
        </div>
    </HotelLayout>
</template>
