<script setup lang="ts">
// Maquette : V1Accueil. « Faire un devis » arrive au lot 2.
import { Link } from '@inertiajs/vue3';
import EtagesRepliables from '@/components/hotel/EtagesRepliables.vue';
import { etatLocataire } from '@/components/hotel/etats';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { Chambre, LigneLocataire, Zone } from '@/types/hotel';
import { euros } from '@/utils/argent';

defineProps<{ aujourdhui: string; zones: Zone[]; en_retard: LigneLocataire[]; a_venir: number; alertes: number }>();

function resume(zone: Zone): string {
    const total = zone.chambres.length;
    const libres = zone.chambres.filter((chambre) => chambre.occupant === null).length;

    return `${total} ${total > 1 ? 'chambres' : 'chambre'}${libres > 0 ? ` · ${libres} ${libres > 1 ? 'libres' : 'libre'}` : ''}`;
}

function retards(zone: Zone): string | null {
    const nombre = zone.chambres.filter((chambre) => (chambre.occupant?.retard_cents ?? 0) + (chambre.occupant?.caf_retard_cents ?? 0) > 0).length;

    return nombre === 0 ? null : `${nombre} ${nombre > 1 ? 'retards' : 'retard'}`;
}

const lien = (chambre: Chambre) =>
    chambre.occupant ? `/hotel/locataires/${chambre.occupant.sejour}` : `/hotel/entrer?chambre=${encodeURIComponent(chambre.numero)}`;
</script>

<template>
    <HotelLayout titre="Accueil">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h1 class="font-titre text-titre font-bold">Bonjour</h1>
                <p class="text-xl text-texte-secondaire">{{ aujourdhui }}</p>
            </div>
            <Link href="/hotel/alertes" class="relative flex min-h-16 min-w-18 flex-col items-center justify-center gap-0.5 rounded-2xl border-2 border-texte bg-white text-[0.9375rem] font-bold transition-colors duration-150 hover:bg-fond">
                <Icone nom="cloche" />Alertes
                <span v-if="alertes > 0" class="absolute -right-2 -top-2 flex h-7 min-w-7 items-center justify-center rounded-full border-2 border-fond bg-retard px-1.5 text-petit text-white">{{ alertes }}<span class="sr-only"> {{ alertes > 1 ? 'nouvelles' : 'nouvelle' }}</span></span>
            </Link>
        </div>

        <section aria-label="Actions" class="mt-5 grid gap-3 sm:grid-cols-3">
            <LienBouton href="/hotel/encaisser" variante="principal" icone="argent" class="min-h-18">Encaisser</LienBouton>
            <LienBouton href="/hotel/entrer" icone="entrer" class="min-h-18">Faire entrer</LienBouton>
            <LienBouton href="/hotel/reserver" icone="calendrier" class="min-h-18">Réserver</LienBouton>
        </section>

        <Link v-if="a_venir > 0" href="/hotel/factures" class="mt-5 flex min-h-16 items-center gap-3 rounded-2xl border-2 border-anthracite bg-white px-4 py-2.5 text-xl transition-colors duration-150 hover:bg-fond">
            <Icone nom="calendrier" />
            <span class="flex-1"><strong>{{ a_venir }} {{ a_venir > 1 ? 'loyers' : 'loyer' }}</strong> à encaisser cette semaine</span>
            <Icone nom="suite" :taille="26" />
        </Link>

        <section v-if="en_retard.length > 0" aria-labelledby="retards" class="mt-6">
            <h2 id="retards" class="mb-2.5 text-2xl font-bold">On attend de l'argent</h2>
            <ul class="flex flex-col gap-2">
                <li v-for="locataire in en_retard" :key="locataire.id">
                    <Link :href="`/hotel/locataires/${locataire.id}`" class="flex min-h-15 items-center justify-between gap-3 rounded-xl border-2 border-retard bg-white px-3.5 py-2 text-xl transition-colors duration-150 hover:bg-fond">
                        <span><strong>{{ locataire.nom }}</strong> · {{ locataire.parti ? 'parti' : `ch. ${locataire.chambre}` }}</span>
                        <strong class="text-right text-retard"><span v-if="locataire.retard_cents > 0" class="block whitespace-nowrap">{{ euros(locataire.retard_cents) }}</span><span v-if="locataire.caf_retard_cents > 0" class="block whitespace-nowrap">CAF {{ euros(locataire.caf_retard_cents) }}</span></strong>
                    </Link>
                </li>
            </ul>
        </section>

        <h2 class="mb-2.5 mt-6 text-2xl font-bold">Les chambres</h2>
        <EtagesRepliables ecran="accueil" :zones="zones" :resume="resume" :alerte="retards" :lien="lien">
            <template #chambre="{ chambre }">
                <span class="min-w-0 flex-1 text-xl font-bold wrap-anywhere">{{ chambre.occupant?.nom ?? 'Chambre libre' }}</span>
                <span v-if="chambre.occupant" class="max-w-1/2 flex-none rounded-lg px-2.5 py-1.5 text-center text-petit font-bold" :class="etatLocataire(chambre.occupant).classes">{{ etatLocataire(chambre.occupant).texte }}</span>
                <span v-else class="flex-none rounded-lg bg-anthracite px-2.5 py-1.5 text-petit font-bold text-white">Faire entrer ›</span>
            </template>
        </EtagesRepliables>

        <Link href="/logout" method="post" as="button" class="mt-8 min-h-12 rounded-xl font-bold underline underline-offset-4">Se déconnecter</Link>
    </HotelLayout>
</template>
