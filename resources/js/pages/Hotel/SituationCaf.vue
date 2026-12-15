<script setup lang="ts">
// Maquette : V1SituationCAF
import { useForm } from '@inertiajs/vue3';
import ChampDate from '@/components/hotel/ChampDate.vue';
import { optionsCaf } from '@/components/hotel/optionsCaf';
import Button from '@/components/ui/Button.vue';
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { SituationCaf } from '@/types/hotel';

const props = defineProps<{ sejour: number; nom: string; prenom: string; caf: SituationCaf; prochaine: { texte: string } }>();

const form = useForm({ caf: (props.caf === 'paid_to_tenant' ? 'none' : props.caf) as SituationCaf | null, date: '' });
const adresse = `/hotel/locataires/${props.sejour}`;
</script>

<template>
    <HotelLayout titre="Sa situation CAF" formulaire>
        <LienRetour :href="adresse">{{ nom }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Sa situation CAF</h1>

        <form class="mt-5 flex flex-col gap-6" novalidate @submit.prevent="form.put(`${adresse}/caf`)">
            <Choix v-model="form.caf" legende="Et la CAF ?" cacher-legende :options="optionsCaf(prenom)" :error="form.errors.caf" />
            <p class="flex gap-2.5 rounded-2xl bg-info-fond px-4 py-3.5 text-info"><Icone nom="info" :taille="24" /><span>Pas de montant à donner : l'appli prend ce que la CAF verse vraiment, même si ça change chaque mois.</span></p>
            <ChampDate v-model="form.date" legende="Depuis quand ?" :propose="`Prochaine facture · ${prochaine.texte}`" :error="form.errors.date" />
            <Button type="submit" size="lg" :loading="form.processing"><template #icone><Icone nom="coche" /></template>Enregistrer</Button>
        </form>
    </HotelLayout>
</template>
