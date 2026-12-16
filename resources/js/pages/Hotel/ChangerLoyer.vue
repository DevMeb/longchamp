<script setup lang="ts">
// Maquette : V1ChangerLoyer
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import ChampDate from '@/components/hotel/ChampDate.vue';
import Button from '@/components/ui/Button.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { Chambre } from '@/types/hotel';
import { euros, saisie } from '@/utils/argent';

const props = defineProps<{ sejour: number; nom: string; loyer_cents: number | null; personnes: number; aujourdhui: string; prochaine: { date: string; texte: string }; chambre: Chambre | null }>();

const form = useForm({ personnes: props.personnes as number | null, loyer: saisie(props.loyer_cents), date: '' });
const adresse = `/hotel/locataires/${props.sejour}`;
const propose = computed(() => (form.personnes === 2 ? props.chambre?.prix_deux_cents : props.chambre?.prix_seul_cents) ?? null);
</script>

<template>
    <HotelLayout titre="Changer son loyer" formulaire>
        <LienRetour :href="adresse">{{ nom }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Changer son loyer</h1>
        <p v-if="loyer_cents !== null" class="text-xl">Aujourd'hui : <strong>{{ euros(loyer_cents) }}</strong> par mois · {{ personnes }} {{ personnes > 1 ? 'personnes' : 'personne' }}</p>

        <form class="mt-5 flex flex-col gap-6" novalidate @submit.prevent="form.put(`${adresse}/loyer`)">
            <Choix v-model="form.personnes" legende="Combien de personnes ?" :colonnes="2" :options="[{ valeur: 1, titre: '1 personne' }, { valeur: 2, titre: '2 personnes' }]" :error="form.errors.personnes" />
            <div class="flex flex-col gap-2">
                <ChampMontant v-model="form.loyer" label="Nouveau loyer" name="loyer" :error="form.errors.loyer" />
                <p v-if="propose !== null" class="text-petit text-texte-secondaire">Prix proposé de la chambre : {{ euros(propose) }}.</p>
            </div>
            <ChampDate v-model="form.date" legende="À partir de quand ?" :propose="`Prochaine facture · ${prochaine.texte}`" :min="prochaine.date" :error="form.errors.date" />
            <p class="text-petit text-texte-secondaire">Les factures déjà payées ne changent pas. Le nouveau loyer commence toujours avec une nouvelle facture.</p>
            <Button type="submit" size="lg" :loading="form.processing"><template #icone><Icone nom="coche" /></template>Enregistrer</Button>
        </form>
    </HotelLayout>
</template>
