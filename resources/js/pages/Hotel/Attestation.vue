<script setup lang="ts">
// Maquettes : V1LocataireDocs, DocAttestation. Le patron relit ce qui sera écrit avant de signer.
import { useForm } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import Icone from '@/components/ui/Icone.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import LigneValeur from '@/components/ui/LigneValeur.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';

const props = defineProps<{ sejour: number; nom: string; contenu: { locataire: string; chambre: string; arrivee: string; sejour: string; loyer: string }; signataire: boolean }>();

const adresse = `/hotel/locataires/${props.sejour}`;
const form = useForm({ loyer: false });
// replace : « Retour » du PDF ramène à la fiche, pas à cet écran
const faire = (): void => form.post(`${adresse}/attestation`, { replace: true });
</script>

<template>
    <HotelLayout titre="Attestation de résidence" formulaire>
        <LienRetour :href="adresse">{{ nom }}</LienRetour>
        <h1 class="font-titre text-titre font-bold">Attestation de résidence</h1>
        <p class="text-texte-secondaire">Vérifiez ce qui sera écrit. Elle portera la date du jour, votre signature et le cachet.</p>

        <form class="mt-5 flex flex-col gap-6" novalidate @submit.prevent="faire">
            <section class="flex flex-col gap-2.5 rounded-2xl border-2 border-bordure bg-white p-4" aria-label="Ce qui sera écrit">
                <LigneValeur nom="Locataire">{{ contenu.locataire }}</LigneValeur>
                <LigneValeur nom="Chambre">{{ contenu.chambre }}</LigneValeur>
                <LigneValeur nom="Là depuis le">{{ contenu.arrivee }}</LigneValeur>
                <p class="border-t-2 border-bordure pt-2.5">{{ contenu.sejour }}.</p>
            </section>
            <label class="flex min-h-16 cursor-pointer items-center gap-3 rounded-2xl border-2 border-champ bg-white px-4 py-2.5">
                <input v-model="form.loyer" type="checkbox" name="loyer" class="size-7 flex-none accent-anthracite">
                <span class="flex flex-col"><strong class="text-xl">Écrire aussi son loyer</strong><span class="text-petit text-texte-secondaire">{{ contenu.loyer }} par mois. Seulement si on vous le demande.</span></span>
            </label>
            <p class="flex gap-2.5 rounded-2xl bg-info-fond px-4 py-3.5 text-info"><Icone nom="info" :taille="24" /><span>Pour une démarche, on demande souvent aussi sa dernière facture : pensez à la joindre.</span></p>
            <p v-if="!signataire" role="alert" class="rounded-2xl bg-attention-fond p-4 font-bold">Il manque le nom de la personne qui signe. Il se règle sur le serveur.</p>
            <Button v-else type="submit" size="lg" :loading="form.processing"><template #icone><Icone nom="coche" /></template>Faire l'attestation</Button>
        </form>
    </HotelLayout>
</template>
