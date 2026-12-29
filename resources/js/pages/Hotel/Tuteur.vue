<script setup lang="ts">
// Pas de maquette : mêmes briques que les autres écrans « Modifier ». Décision du 15/12/2026 (§ 0, point 2).
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import Icone from '@/components/ui/Icone.vue';
import Input from '@/components/ui/Input.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';

interface Tuteur { nom: string; telephone: string; adresses: { nom: string; email: string }[] }

const props = defineProps<{ sejour: number; locataire: string; tuteur: Tuteur; connus: Tuteur[] }>();

const adresse = `/hotel/locataires/${props.sejour}`;
const form = useForm({ nom: props.tuteur.nom, telephone: props.tuteur.telephone, adresses: props.tuteur.adresses.map((a) => ({ ...a })) });
const erreurs = computed(() => form.errors as Record<string, string | undefined>);
const proposes = computed(() => {
    const debut = form.nom.trim().toLowerCase();

    return debut.length < 2 ? [] : props.connus.filter((c) => c.nom.toLowerCase().includes(debut) && c.nom !== form.nom);
});

function reprendre(connu: Tuteur): void {
    form.nom = connu.nom;
    form.telephone = connu.telephone;
    form.adresses = connu.adresses.map((a) => ({ ...a }));
}
</script>

<template>
    <HotelLayout titre="Son tuteur" formulaire>
        <LienRetour :href="adresse">{{ locataire }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Son tuteur</h1>
        <p class="text-texte-secondaire">UDAF, mandataire… Les factures restent au nom du locataire.</p>

        <form class="mt-5 flex flex-col gap-6" novalidate @submit.prevent="form.put(`${adresse}/tuteur`)">
            <Input v-model="form.nom" label="Organisme ou personne" name="nom" autocomplete="off" :error="form.errors.nom" />
            <div v-if="proposes.length > 0" class="flex flex-col gap-2.5 rounded-2xl bg-attention-fond p-4">
                <p class="font-bold">Déjà connu ?</p>
                <button v-for="connu in proposes" :key="connu.nom" type="button" class="min-h-15 rounded-xl border-2 border-texte bg-white px-4 py-2 text-left font-bold" @click="reprendre(connu)">{{ connu.nom }}</button>
            </div>
            <Input v-model="form.telephone" label="Téléphone (facultatif)" name="telephone" type="tel" autocomplete="off" :error="form.errors.telephone" />

            <fieldset class="flex min-w-0 flex-col gap-4">
                <legend class="mb-2.5 text-xl font-bold">Les factures sont envoyées à</legend>
                <div v-for="(ligne, index) in form.adresses" :key="index" class="flex flex-col gap-3 rounded-2xl border-2 border-bordure bg-white p-4">
                    <Input v-model="ligne.nom" label="Nom (facultatif)" :name="`nom-${index}`" autocomplete="off" />
                    <Input v-model="ligne.email" label="E-mail" :name="`email-${index}`" type="email" autocomplete="off" autocapitalize="none" :error="erreurs[`adresses.${index}.email`]" />
                    <button type="button" class="min-h-12 self-start rounded-xl font-bold text-retard underline underline-offset-4" @click="form.adresses.splice(index, 1)">Retirer cette adresse</button>
                </div>
                <Button v-if="form.adresses.length < 6" variant="secondary" @click="form.adresses.push({ nom: '', email: '' })">Ajouter une adresse</Button>
            </fieldset>

            <p class="flex gap-2.5 rounded-2xl bg-info-fond px-4 py-3.5 text-info"><Icone nom="info" :taille="24" /><span>Sur chaque facture, le bouton « Envoyer au tuteur » copie ces adresses. La facture reste au nom de {{ locataire }}.</span></p>
            <Button type="submit" size="lg" :loading="form.processing"><template #icone><Icone nom="coche" /></template>Enregistrer</Button>
        </form>
    </HotelLayout>
</template>
