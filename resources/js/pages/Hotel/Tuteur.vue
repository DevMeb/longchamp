<script setup lang="ts">
// Pas de maquette : mêmes briques que les autres écrans « Modifier ». Décision du 15/12/2026 (§ 0, point 2).
import { computed, ref } from 'vue';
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
// Tuteurs des autres locataires : proposés d'emblée quand il n'en a pas ; taper un nom réduit la liste
const choisir = ref(props.tuteur.nom === '');
const repris = ref(false);
// Nom enregistré ou repris : tant qu'il n'est pas retouché, toute la liste reste visible
const nomDeDepart = ref(props.tuteur.nom);
const autres = computed(() => props.connus.filter((c) => c.nom !== form.nom.trim()));
const proposes = computed(() => {
    const debut = form.nom === nomDeDepart.value ? '' : form.nom.trim().toLowerCase();

    return autres.value.filter((c) => c.nom.toLowerCase().includes(debut));
});

function reprendre(connu: Tuteur): void {
    form.nom = connu.nom;
    nomDeDepart.value = connu.nom;
    form.telephone = connu.telephone;
    form.adresses = connu.adresses.map((a) => ({ ...a }));
    form.clearErrors();
    choisir.value = false;
    repris.value = true;
}
</script>

<template>
    <HotelLayout titre="Son tuteur" formulaire>
        <LienRetour :href="adresse">{{ locataire }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Son tuteur</h1>
        <p class="text-texte-secondaire">UDAF, mandataire… Les factures restent au nom du locataire.</p>

        <form class="mt-5 flex flex-col gap-6" novalidate @submit.prevent="form.put(`${adresse}/tuteur`)">
            <section v-if="choisir && proposes.length > 0" class="flex flex-col gap-2.5 rounded-2xl bg-attention-fond p-4" aria-label="Tuteurs déjà connus">
                <p class="text-xl font-bold">Choisir un tuteur déjà connu</p>
                <button v-for="connu in proposes" :key="connu.nom" type="button" class="flex min-h-15 min-w-0 flex-col justify-center rounded-xl border-2 border-texte bg-white px-4 py-2 text-left" @click="reprendre(connu)">
                    <span class="font-bold wrap-anywhere">{{ connu.nom }}</span>
                    <span v-for="a in connu.adresses" :key="a.email" class="text-petit text-texte-secondaire wrap-anywhere">{{ a.email }}</span>
                </button>
                <p v-if="form.nom === ''">C'est un nouveau tuteur ? Écrivez son nom ci-dessous.</p>
            </section>
            <Button v-else-if="!choisir && autres.length > 0" variant="secondary" @click="choisir = true">Choisir un autre tuteur déjà connu</Button>
            <p v-if="repris && !choisir" role="status" class="font-bold text-ajour">Informations reprises.{{ form.adresses.length > 1 ? ` Gardez seulement les adresses qui suivent ${locataire}` : ' Vérifiez' }}, puis enregistrez.</p>
            <Input v-model="form.nom" label="Organisme ou personne" name="nom" autocomplete="off" :error="form.errors.nom" />
            <Input v-model="form.telephone" label="Téléphone (facultatif)" name="telephone" type="tel" autocomplete="off" :error="form.errors.telephone" />

            <fieldset class="flex min-w-0 flex-col gap-4">
                <legend class="mb-2.5 text-xl font-bold">Les factures sont envoyées à</legend>
                <div v-for="(ligne, index) in form.adresses" :key="index" class="flex flex-col gap-3 rounded-2xl border-2 border-bordure bg-white p-4">
                    <Input v-model="ligne.nom" label="Nom (facultatif)" :name="`nom-${index}`" autocomplete="off" />
                    <Input v-model="ligne.email" label="E-mail" :name="`email-${index}`" type="email" autocomplete="off" autocapitalize="none" :error="erreurs[`adresses.${index}.email`]" />
                    <button type="button" class="min-h-12 self-start rounded-xl font-bold text-retard underline underline-offset-4" @click="form.adresses.splice(index, 1)">Retirer cette adresse</button>
                </div>
                <p v-if="erreurs.adresses" role="alert" class="font-bold text-retard">{{ erreurs.adresses }}</p>
                <Button v-if="form.adresses.length < 6" variant="secondary" @click="form.adresses.push({ nom: '', email: '' })">Ajouter une adresse</Button>
            </fieldset>

            <p class="flex gap-2.5 rounded-2xl bg-info-fond px-4 py-3.5 text-info"><Icone nom="info" :taille="24" /><span>Sur chaque facture, le bouton « Envoyer au tuteur » copie ces adresses. La facture reste à son nom.</span></p>
            <Button type="submit" size="lg" :loading="form.processing"><template #icone><Icone nom="coche" /></template>Enregistrer</Button>
        </form>
    </HotelLayout>
</template>
