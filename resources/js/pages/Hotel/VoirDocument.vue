<script setup lang="ts">
// Maquette : V1Document. Un document reste dans l'application, avec un retour : ouvert seul, un PDF n'a aucun
// bouton dans l'application installée sur un iPhone.
import { onMounted, ref, useTemplateRef } from 'vue';
import { router } from '@inertiajs/vue3';
import EnvoyerAuTuteur from '@/components/hotel/EnvoyerAuTuteur.vue';
import Button from '@/components/ui/Button.vue';
import Icone from '@/components/ui/Icone.vue';
import { chargerPdf, usePartage } from '@/composables/usePartage';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { TuteurFacture } from '@/types/hotel';
import { dessinerPdf } from '@/utils/pdf';

const props = defineProps<{ titre: string; adresse: string; fichier: string | null; retour: string; tuteur: TuteurFacture | null }>();

const { partage, enCours, erreur: envoiRate, envoyer } = usePartage();
const pdf = ref<Blob | null>(null);
const etat = ref<'charge' | 'pret' | 'erreur'>('charge');
const grand = ref(false);
// Dans l'application installée, un nouvel onglet n'a pas de bouton pour revenir
const installee = ref(true);
const cadre = useTemplateRef<HTMLDivElement>('cadre');

async function charger(): Promise<void> {
    if (props.fichier === null) return;
    etat.value = 'charge';
    try {
        pdf.value = await chargerPdf(props.adresse);
        const pages = await dessinerPdf(await pdf.value.arrayBuffer());
        pages.forEach((page, rang) => {
            page.className = 'block h-auto w-full bg-white shadow-md';
            page.setAttribute('role', 'img');
            page.setAttribute('aria-label', `${props.titre}, page ${rang + 1} sur ${pages.length}`);
        });
        cadre.value?.replaceChildren(...pages);
        etat.value = 'pret';
    } catch (e) {
        console.warn('Document non affiché', e);
        etat.value = 'erreur';
    }
}

/** Écran d'avant, à l'endroit où il était ; document ouvert directement par son adresse : sa page. */
function revenir(): void {
    if (window.history.length > 1) {
        window.history.back();
    } else {
        router.visit(props.retour);
    }
}

onMounted(() => {
    installee.value = window.matchMedia('(display-mode: standalone)').matches;
    void charger();
});
</script>

<template>
    <HotelLayout :titre="titre" formulaire>
        <a :href="retour" class="-mt-2 inline-flex min-h-12 items-center gap-2 rounded-xl font-bold text-anthracite" @click.prevent="revenir"><Icone nom="retour" :taille="24" />Retour</a>
        <h1 class="font-titre text-titre font-bold">{{ titre }}</h1>

        <div class="mt-4 flex flex-col gap-3.5">
            <div class="overflow-auto rounded-2xl bg-bordure p-3" tabindex="0" role="group" :aria-label="titre" :aria-busy="fichier !== null && etat === 'charge'">
                <img v-if="fichier === null" v-show="etat !== 'erreur'" :src="adresse" :alt="titre" class="mx-auto block h-auto" :class="grand ? 'w-[220%] max-w-none' : 'max-w-full'" @load="etat = 'pret'" @error="etat = 'erreur'">
                <div v-else v-show="etat === 'pret'" ref="cadre" class="flex flex-col gap-3" :class="grand ? 'w-[220%]' : 'w-full'"></div>
                <p v-if="etat === 'charge'" role="status" class="flex min-h-72 flex-col items-center justify-center gap-3 text-xl"><span class="inline-block size-8 animate-spin rounded-full border-3 border-current border-t-transparent" aria-hidden="true"></span>Le document arrive…</p>
                <div v-if="etat === 'erreur'" role="alert" class="flex min-h-72 flex-col items-center justify-center gap-4 text-center">
                    <p class="text-xl font-bold">Le document ne s'affiche pas.</p>
                    <Button v-if="fichier !== null" @click="charger">Réessayer</Button>
                    <p v-else>Revenez en arrière, puis rouvrez-le.</p>
                </div>
            </div>

            <Button v-if="etat === 'pret'" :variant="fichier === null ? 'primary' : 'secondary'" :aria-pressed="grand" @click="grand = !grand">{{ grand ? 'Réduire' : 'Voir en grand' }}</Button>
            <template v-if="fichier !== null && pdf !== null">
                <EnvoyerAuTuteur v-if="tuteur" :tuteur="tuteur" :pdf="pdf" :fichier="fichier" />
                <Button v-if="partage" :variant="tuteur ? 'secondary' : 'primary'" :loading="enCours" @click="envoyer(pdf, `${fichier}.pdf`, fichier)">
                    <template #icone><Icone nom="envoyer" /></template>
                    Envoyer ou imprimer
                </Button>
                <p v-if="envoiRate" role="alert" class="font-bold text-retard">L'envoi n'a pas marché. Réessayez.</p>
                <a v-if="!installee" :href="adresse" target="_blank" rel="noopener" class="flex min-h-12 items-center justify-center rounded-xl font-bold underline underline-offset-4">Ouvrir le PDF dans un nouvel onglet</a>
            </template>
        </div>
    </HotelLayout>
</template>
