<script setup lang="ts">
// Maquette : V1Chambre. Les états des lieux s'ajoutent au lot 2.
import { Link } from '@inertiajs/vue3';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { Chambre, Location } from '@/types/hotel';
import { euros } from '@/utils/argent';

defineProps<{ chambre: Chambre; historique: Location[] }>();
</script>

<template>
    <HotelLayout :titre="`Chambre ${chambre.numero}`">
        <LienRetour href="/hotel/chambres">Chambres</LienRetour>
        <h1 class="font-titre text-titre font-bold">Chambre {{ chambre.numero }}</h1>
        <p class="text-texte-secondaire">{{ chambre.zone }} · {{ chambre.equipement }}</p>

        <div class="mt-5 flex flex-col gap-5">
            <Link v-if="chambre.occupant" :href="`/hotel/locataires/${chambre.occupant.sejour}`" class="flex items-center gap-3 rounded-2xl px-4 py-3.5" :class="chambre.occupant.reserve ? 'bg-bordure text-texte' : 'bg-ajour-fond text-ajour'">
                <Icone nom="locataire" />
                <span class="flex flex-col">
                    <span class="text-petit font-bold">{{ chambre.occupant.reserve ? 'Réservée pour' : 'Occupée par' }}</span>
                    <span class="text-2xl font-bold">{{ chambre.occupant.nom }}<template v-if="chambre.occupant.loyer_cents !== null"> · {{ euros(chambre.occupant.loyer_cents) }}</template></span>
                    <span class="text-petit">{{ chambre.occupant.reserve ? 'arrive' : 'depuis' }} le {{ chambre.occupant.depuis }}</span>
                </span>
                <Icone nom="suite" :taille="26" class="ml-auto" />
            </Link>
            <template v-else>
                <p class="rounded-2xl bg-attention px-4 py-3.5 text-2xl font-bold">Libre</p>
                <div class="grid gap-3 sm:grid-cols-2">
                    <LienBouton :href="`/hotel/entrer?chambre=${encodeURIComponent(chambre.numero)}`" variante="principal" icone="entrer">Faire entrer</LienBouton>
                    <LienBouton :href="`/hotel/reserver?chambre=${encodeURIComponent(chambre.numero)}`" icone="calendrier">Réserver</LienBouton>
                </div>
            </template>

            <section aria-labelledby="prix" class="flex flex-col gap-2.5 rounded-2xl border-3 border-anthracite bg-white p-4">
                <h2 id="prix" class="text-xl font-bold">Prix proposé</h2>
                <dl class="flex flex-col gap-2">
                    <div class="flex justify-between gap-3"><dt>Seul</dt><dd class="font-bold">{{ euros(chambre.prix_seul_cents) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt>À deux</dt><dd class="font-bold">{{ chambre.prix_deux_cents === null ? 'Pas de prix' : euros(chambre.prix_deux_cents) }}</dd></div>
                </dl>
                <p class="text-petit text-texte-secondaire">
                    Pour les prochains locataires.
                    <template v-if="chambre.occupant && chambre.occupant.loyer_cents !== null">{{ chambre.occupant.nom }} garde {{ euros(chambre.occupant.loyer_cents) }}.</template>
                </p>
                <Link :href="`/hotel/chambres/${encodeURIComponent(chambre.numero)}/prix`" class="flex min-h-16 items-center justify-center rounded-2xl border-2 border-texte px-5 text-center text-xl font-bold transition-colors duration-200 hover:bg-fond">Changer le prix proposé</Link>
            </section>

            <section aria-labelledby="historique">
                <h2 id="historique" class="mb-2.5 text-xl font-bold">Qui l'a louée</h2>
                <p v-if="historique.length === 0" class="text-texte-secondaire">Personne avant{{ chambre.occupant ? ` ${chambre.occupant.nom}` : ' pour l’instant' }}</p>
                <ul v-else class="flex flex-col gap-2.5">
                    <li v-for="(location, index) in historique" :key="index">
                        <Link :href="`/hotel/locataires/${location.sejour}`" class="flex min-h-17 items-center gap-3 rounded-xl border-2 border-bordure bg-white px-3 py-2 transition-colors duration-150 hover:bg-fond">
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span class="font-bold">{{ location.nom }}</span>
                            <span class="text-petit text-texte-secondaire">{{ location.periode }}</span>
                        </span>
                        <span v-if="location.loyer_cents !== null" class="font-bold">{{ euros(location.loyer_cents) }}</span>
                        </Link>
                    </li>
                </ul>
            </section>
        </div>
    </HotelLayout>
</template>
