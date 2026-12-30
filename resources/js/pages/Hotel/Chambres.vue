<script setup lang="ts">
// Maquette : V1Chambres
import EtagesRepliables from '@/components/hotel/EtagesRepliables.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { Chambre, Zone } from '@/types/hotel';
import { euros } from '@/utils/argent';

defineProps<{ zones: Zone[]; reglement: boolean }>();

function resume(zone: Zone): string {
    const total = zone.chambres.length;
    const avecWc = zone.chambres.filter((chambre) => chambre.wc).length;
    const nombre = `${total} ${total > 1 ? 'chambres' : 'chambre'}`;

    if (zone.chambres.every((chambre) => chambre.partagee)) {
        return `${nombre} · cuisine et WC partagés`;
    }

    return avecWc > 0 ? `${nombre} · ${avecWc} avec WC` : nombre;
}

function occupation(chambre: Chambre): string {
    if (chambre.occupant === null) {
        return 'Libre';
    }
    const { nom, loyer_cents: loyer, reserve } = chambre.occupant;
    if (reserve) {
        return `Réservée · ${nom}`;
    }

    return loyer === null ? nom : `${nom} · ${euros(loyer)}`;
}
</script>

<template>
    <HotelLayout titre="Chambres">
        <h1 class="font-titre text-titre font-bold">Chambres</h1>
        <p class="text-xl text-texte-secondaire">Le carnet de chaque chambre</p>
        <p class="mb-4 mt-1.5 text-petit text-texte-secondaire">Numéros, étages et équipements sont fixes. Touchez une chambre pour voir qui l'a louée et à quel prix.</p>

        <EtagesRepliables ecran="chambres" :zones="zones" :resume="resume">
            <template #chambre="{ chambre }">
                <span class="flex min-w-0 flex-1 flex-col gap-1">
                    <span class="self-start rounded-lg px-2.5 py-1 text-petit font-bold" :class="chambre.occupant?.reserve ? 'bg-bordure text-texte' : chambre.occupant ? 'bg-ajour-fond text-ajour' : 'bg-attention text-texte'">{{ occupation(chambre) }}</span>
                    <span class="font-bold">Prix proposé : {{ euros(chambre.prix_seul_cents) }}<template v-if="chambre.prix_deux_cents !== null"> · {{ euros(chambre.prix_deux_cents) }} à deux</template></span>
                    <span class="text-petit text-texte-secondaire">{{ chambre.equipement }}</span>
                </span>
                <Icone nom="suite" :taille="26" />
            </template>
        </EtagesRepliables>
        <LienBouton v-if="reglement" href="/hotel/reglement/pdf/voir" icone="facture" class="mt-5">Règlement intérieur à afficher</LienBouton>
    </HotelLayout>
</template>
