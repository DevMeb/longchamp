<script setup lang="ts">
// Maquette : V1Notifications. Les réglages et le push arrivent au lot 2.
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Icone from '@/components/ui/Icone.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';

interface Alerte { id: string; titre: string; detail: string; action: string; lue: boolean; quand: string; groupe: string }

const props = defineProps<{ alertes: Alerte[] }>();

const groupes = computed(() => ['Aujourd’hui', 'Cette semaine', 'Avant']
    .map((nom) => ({ nom, alertes: props.alertes.filter((a) => a.groupe === nom) }))
    .filter((groupe) => groupe.alertes.length > 0));
const nouvelles = computed(() => props.alertes.some((a) => !a.lue));
</script>

<template>
    <HotelLayout titre="Alertes">
        <LienRetour href="/hotel">Accueil</LienRetour>
        <h1 class="font-titre text-titre font-bold">Alertes</h1>

        <p v-if="alertes.length === 0" class="mt-5 rounded-2xl border-2 border-bordure bg-white p-5">Aucune alerte. Tout va bien.</p>
        <section v-for="groupe in groupes" :key="groupe.nom" class="mt-5">
            <h2 class="mb-2.5 text-xl font-bold">{{ groupe.nom }}</h2>
            <ul class="flex flex-col gap-2.5">
                <li v-for="alerte in groupe.alertes" :key="alerte.id" class="flex flex-col gap-3 rounded-2xl border-2 bg-white p-4" :class="alerte.lue ? 'border-bordure' : 'border-texte'">
                    <div class="flex items-start gap-3">
                        <Icone nom="cloche" />
                        <div class="min-w-0 flex-1">
                            <p class="text-xl font-bold">{{ alerte.titre }}</p>
                            <p>{{ alerte.detail }}</p>
                            <p class="text-petit text-texte-secondaire">{{ alerte.quand }}</p>
                        </div>
                        <strong v-if="!alerte.lue" class="flex-none rounded-lg bg-attention px-2 py-1 text-petit">Nouveau</strong>
                    </div>
                    <Link :href="`/hotel/alertes/${alerte.id}/ouvrir`" method="post" as="button" class="min-h-14 rounded-xl border-2 border-texte bg-white px-4 text-xl font-bold transition-colors duration-150 hover:bg-fond">{{ alerte.action }}</Link>
                </li>
            </ul>
        </section>
        <Link v-if="nouvelles" href="/hotel/alertes/lues" method="post" as="button" preserve-scroll class="mt-5 min-h-12 rounded-xl font-bold underline underline-offset-4">Tout marquer comme lu</Link>
    </HotelLayout>
</template>
