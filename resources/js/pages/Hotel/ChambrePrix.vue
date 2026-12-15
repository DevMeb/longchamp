<script setup lang="ts">
// Maquette : V1ChambreModifier
import { useForm } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Icone from '@/components/ui/Icone.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { Chambre } from '@/types/hotel';
import { euros, saisie } from '@/utils/argent';

const props = defineProps<{ chambre: Chambre }>();

const adresse = `/hotel/chambres/${encodeURIComponent(props.chambre.numero)}`;
const form = useForm({
    prix_seul: saisie(props.chambre.prix_seul_cents),
    prix_deux: saisie(props.chambre.prix_deux_cents),
});
</script>

<template>
    <HotelLayout :titre="`Prix proposé · chambre ${chambre.numero}`" formulaire>
        <LienRetour :href="adresse">Chambre {{ chambre.numero }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Prix proposé</h1>
        <p class="text-texte-secondaire">Chambre {{ chambre.numero }} · {{ chambre.zone }} · {{ chambre.equipement }}</p>

        <form class="mt-5 flex flex-col gap-5.5" novalidate @submit.prevent="form.put(`${adresse}/prix`)">
            <ChampMontant v-model="form.prix_seul" label="Pour 1 personne" name="prix_seul" :error="form.errors.prix_seul" />
            <ChampMontant v-model="form.prix_deux" label="Pour 2 personnes" name="prix_deux" :error="form.errors.prix_deux" />

            <p class="flex gap-2.5 rounded-2xl bg-info-fond px-4 py-3.5 text-info">
                <Icone nom="info" :taille="24" />
                <span>
                    Ce prix sert aux <strong>prochains locataires</strong>.
                    <template v-if="chambre.occupant && chambre.occupant.loyer_cents !== null">{{ chambre.occupant.nom }}, qui est dans la chambre, garde son loyer de {{ euros(chambre.occupant.loyer_cents) }}.</template>
                </span>
            </p>
            <p class="text-petit text-texte-secondaire">Le numéro, l'étage et les équipements de la chambre ne se modifient pas.</p>

            <Button type="submit" size="lg" :loading="form.processing">
                <template #icone><Icone nom="coche" /></template>
                Enregistrer
            </Button>
        </form>
    </HotelLayout>
</template>
