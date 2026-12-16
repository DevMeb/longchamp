<script setup lang="ts">
// Étages repliables, communs à l'accueil et à l'écran Chambres
import { useId } from 'vue';
import { Link } from '@inertiajs/vue3';
import Icone from '@/components/ui/Icone.vue';
import { useEtageOuvert } from '@/composables/useEtageOuvert';
import type { Chambre, Zone } from '@/types/hotel';

const props = defineProps<{
    ecran: string;
    zones: Zone[];
    resume: (zone: Zone) => string;
    /** Pastille rouge à côté du nom de l'étage, visible même replié */
    alerte?: (zone: Zone) => string | null;
    lien?: (chambre: Chambre) => string;
}>();

const adresse = (chambre: Chambre) => props.lien?.(chambre) ?? `/hotel/chambres/${encodeURIComponent(chambre.numero)}`;
defineSlots<{ chambre(props: { chambre: Chambre }): unknown }>();

const { ouvert, basculer } = useEtageOuvert(props.ecran);
const id = useId();
</script>

<template>
    <p v-if="zones.length === 0" class="rounded-2xl border-2 border-bordure bg-white p-5">Aucune chambre n'est encore saisie. Demandez à Mehdi.</p>

    <div v-else class="flex flex-col gap-2.5">
        <section v-for="zone in zones" :key="zone.code" class="overflow-hidden rounded-2xl border-2 border-bordure bg-white">
            <h3>
                <button
                    type="button"
                    :aria-expanded="ouvert === zone.code"
                    :aria-controls="`${id}-${zone.code}`"
                    class="flex min-h-19 w-full items-center gap-3 px-4 py-3.5 text-left transition-colors duration-150 -outline-offset-3 hover:bg-fond"
                    @click="basculer(zone.code)"
                >
                    <span class="flex flex-1 flex-col gap-1">
                        <span class="text-xl font-bold">{{ zone.nom }}</span>
                        <span class="text-petit text-texte-secondaire">{{ resume(zone) }}</span>
                    </span>
                    <span v-if="alerte?.(zone)" class="flex-none rounded-full bg-retard px-2.5 py-1 text-petit font-bold text-white">{{ alerte(zone) }}</span>
                    <Icone :nom="ouvert === zone.code ? 'haut' : 'bas'" />
                </button>
            </h3>
            <ul v-show="ouvert === zone.code" :id="`${id}-${zone.code}`" class="divide-y divide-bordure border-t-2 border-bordure px-2.5 pb-2">
                <li v-for="chambre in zone.chambres" :key="chambre.numero">
                    <Link :href="adresse(chambre)" class="flex min-h-17 items-center gap-3 rounded-xl px-1.5 py-2 -outline-offset-3 transition-colors duration-150 hover:bg-fond">
                        <span class="flex min-h-12 min-w-12 flex-none items-center justify-center rounded-xl bg-texte px-1.5 text-xl font-bold text-white"><span class="sr-only">Chambre </span>{{ chambre.numero }}</span>
                        <slot name="chambre" :chambre="chambre" />
                    </Link>
                </li>
            </ul>
        </section>
    </div>
</template>
