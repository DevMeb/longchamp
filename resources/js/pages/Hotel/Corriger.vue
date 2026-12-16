<script setup lang="ts">
// Pas de maquette : mêmes briques que les autres écrans « Modifier ». Audit métier du 16/12/2026, § 2.1.
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import ChampJour from '@/components/hotel/ChampJour.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import Icone from '@/components/ui/Icone.vue';
import Input from '@/components/ui/Input.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import { saisie } from '@/utils/argent';

const props = defineProps<{
    sejour: number; locataire: string; chambre: string | null; prenom: string; nom: string; telephone: string;
    caution_cents: number; jour: number | null; annulable: boolean;
}>();

const adresse = `/hotel/locataires/${props.sejour}`;
const form = useForm({
    prenom: props.prenom, nom: props.nom, telephone: props.telephone,
    caution: props.caution_cents === 0 ? '0' : saisie(props.caution_cents),
    jour: props.jour === null ? '' : String(props.jour),
});
const annulation = useForm({});
const annuler = ref(false);
</script>

<template>
    <HotelLayout titre="Corriger sa fiche" formulaire>
        <LienRetour :href="adresse">{{ locataire }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Corriger sa fiche</h1>
        <p class="text-texte-secondaire">Les factures et reçus déjà faits seront refaits avec le bon nom, sous le même numéro.</p>

        <form class="mt-5 flex flex-col gap-6" novalidate @submit.prevent="form.put(`${adresse}/corriger`)">
            <Input v-model="form.prenom" label="Prénom" name="prenom" autocomplete="off" :error="form.errors.prenom" />
            <Input v-model="form.nom" label="Nom" name="nom" autocomplete="off" :error="form.errors.nom" />
            <Input v-model="form.telephone" label="Téléphone (facultatif)" name="telephone" type="tel" autocomplete="off" :error="form.errors.telephone" />
            <ChampMontant v-model="form.caution" label="Caution reçue" name="caution" :error="form.errors.caution" />
            <ChampJour v-if="jour !== null" v-model="form.jour" :label="`${prenom} paie son loyer`" :error="form.errors.jour" />
            <Button type="submit" size="lg" :loading="form.processing"><template #icone><Icone nom="coche" /></template>Enregistrer</Button>
        </form>

        <section v-if="annulable" class="mt-8 border-t-2 border-bordure pt-5">
            <button v-if="!annuler" type="button" class="min-h-12 rounded-xl text-left font-bold text-retard underline underline-offset-4" @click="annuler = true">Mauvaise chambre, mauvais loyer ? Annuler cette entrée</button>
            <div v-else class="flex flex-col gap-2.5 rounded-2xl border-3 border-retard bg-white p-4">
                <p>L'entrée de {{ prenom }} est effacée : la chambre {{ chambre }} redevient libre, la facture, le paiement et la caution sont annulés. <strong>Rendez l'argent reçu, ou refaites l'entrée.</strong></p>
                <Button variant="danger" :loading="annulation.processing" @click="annulation.post(`${adresse}/entree/annuler`)">Oui, annuler l'entrée</Button>
                <Button variant="secondary" @click="annuler = false">Ne rien changer</Button>
            </div>
        </section>
    </HotelLayout>
</template>
