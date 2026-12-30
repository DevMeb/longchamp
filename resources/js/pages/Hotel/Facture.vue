<script setup lang="ts">
// Maquette : V1Facture, plus « Annuler » et « Refaire la facture » (décision du 15/12/2026)
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import EnvoyerAuTuteur from '@/components/hotel/EnvoyerAuTuteur.vue';
import { etatsFacture } from '@/components/hotel/etats';
import Button from '@/components/ui/Button.vue';
import ChampMontant from '@/components/ui/ChampMontant.vue';
import DocumentActions from '@/components/ui/DocumentActions.vue';
import Input from '@/components/ui/Input.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import LigneValeur from '@/components/ui/LigneValeur.vue';
import { usePdfPret } from '@/composables/usePartage';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { LigneFacture, TuteurFacture } from '@/types/hotel';
import { euros, saisie } from '@/utils/argent';

interface DetailFacture extends LigneFacture {
    sejour: number;
    present: boolean;
    prenom: string;
    libelle: string;
    fichier: string;
    version: number;
    tuteur: TuteurFacture | null;
    locataire_cents: number;
    corrigeable: boolean;
    divers: boolean;
    lignes: { libelle: string; cents: number }[];
    remarque: string | null;
    annulee_le: string | null;
    motif: string | null;
    refaite: { id: number; numero: string } | null;
}

const props = defineProps<{ facture: DetailFacture }>();

const action = ref<'corriger' | 'annuler' | null>(null);
const adresse = computed(() => `/hotel/factures/${props.facture.id}`);
const pdf = usePdfPret(() => `${adresse.value}/pdf`, () => props.facture.version);
const correction = useForm({ montant: saisie(props.facture.total_cents) });
const annulation = useForm({ motif: '' });
const refaire = useForm({});
// « Refaire » mène au même écran pour une autre facture : repartir de zéro
watch(() => props.facture.id, () => {
    action.value = null;
    correction.montant = saisie(props.facture.total_cents);
    annulation.reset();
});
const fermer = { onSuccess: () => { action.value = null; } };
</script>

<template>
    <HotelLayout :titre="`Facture ${facture.numero}`">
        <LienRetour href="/hotel/factures">Factures</LienRetour>
        <h1 class="font-titre text-titre font-bold">Facture {{ facture.numero }}</h1>
        <p class="text-xl"><Link :href="`/hotel/locataires/${facture.sejour}`" class="rounded-sm font-bold underline underline-offset-4">{{ facture.nom }}</Link> · chambre {{ facture.chambre }}</p>

        <div class="mt-5 flex flex-col gap-5">
            <p class="rounded-2xl px-4 py-3 text-xl font-bold" :class="etatsFacture[facture.etat].classes">
                {{ etatsFacture[facture.etat].texte }}<template v-if="facture.etat === 'annulee'"> le {{ facture.annulee_le }}</template><template v-else-if="facture.etat !== 'payee'"> · {{ facture.etat === 'retard' ? 'depuis le' : 'le' }} {{ facture.echeance }}</template>
            </p>
            <div v-if="facture.etat === 'annulee'" class="flex flex-col gap-3 rounded-2xl border-2 border-bordure bg-white p-4">
                <p>Motif : {{ facture.motif }}</p>
                <p v-if="facture.refaite">Refaite : <Link :href="`/hotel/factures/${facture.refaite.id}`" class="rounded-sm font-bold underline underline-offset-4">facture {{ facture.refaite.numero }}</Link></p>
                <p v-else-if="facture.divers">Annulée par erreur ? Faites-en une nouvelle depuis sa fiche.</p>
                <template v-else>
                    <p>Annulée par erreur ? Refaites-la : elle aura un nouveau numéro.</p>
                    <Button variant="secondary" :loading="refaire.processing" @click="refaire.post(`${adresse}/refaire`)">Refaire la facture</Button>
                </template>
            </div>

            <section class="flex flex-col gap-2.5 rounded-2xl border-2 border-bordure bg-white p-4">
                <LigneValeur v-if="facture.periode" nom="Période">{{ facture.periode }}</LigneValeur>
                <LigneValeur v-for="ligne in facture.lignes" :key="ligne.libelle" :nom="ligne.libelle">{{ euros(ligne.cents) }}</LigneValeur>
                <p v-if="facture.remarque" class="text-petit text-texte-secondaire wrap-anywhere">{{ facture.remarque }}</p>
                <LigneValeur :nom="facture.divers ? 'Total' : facture.libelle">{{ euros(facture.total_cents) }}</LigneValeur>
                <template v-if="facture.etat !== 'annulee'">
                    <LigneValeur :nom="`Payé par ${facture.prenom}`">{{ euros(facture.locataire_cents) }}</LigneValeur>
                    <LigneValeur v-if="!facture.divers" nom="Payé par la CAF">{{ euros(facture.caf_cents) }}</LigneValeur>
                    <div class="border-t-2 border-bordure pt-2.5 text-xl"><LigneValeur nom="Reste">{{ euros(facture.reste_cents) }}</LigneValeur></div>
                </template>
            </section>

            <LienBouton v-if="facture.reste_cents > 0" :href="`/hotel/encaisser?locataire=${facture.sejour}&facture=${facture.id}`" variante="principal" icone="argent">Encaisser</LienBouton>
            <EnvoyerAuTuteur v-if="facture.tuteur" :tuteur="facture.tuteur" :pdf="pdf ?? `${adresse}/pdf`" :fichier="facture.fichier" />
            <DocumentActions :adresse="`${adresse}/pdf`" :fichier="`${facture.fichier}.pdf`" :titre="facture.fichier" :pdf="pdf" />
            <p v-if="facture.etat === 'annulee'" class="text-petit text-texte-secondaire">Ce PDF date d'avant l'annulation : il ne vaut plus.</p>

            <section v-if="facture.corrigeable" class="flex flex-col gap-3 rounded-2xl border-2 border-bordure bg-white p-4">
                <p>Personne n'a encore payé : vous pouvez <strong>corriger le montant</strong>.</p>
                <form v-if="action === 'corriger'" class="flex flex-col gap-3" novalidate @submit.prevent="correction.put(adresse, fermer)">
                    <ChampMontant v-model="correction.montant" label="Nouveau montant" name="montant" :error="correction.errors.montant" />
                    <Button type="submit" :loading="correction.processing">Enregistrer</Button>
                </form>
                <Button v-else variant="secondary" @click="action = 'corriger'">Corriger le montant</Button>
                <p class="text-petit text-texte-secondaire">Dès qu'un paiement est enregistré, le montant ne se change plus.</p>
            </section>

            <section v-if="facture.etat !== 'annulee'">
                <form v-if="action === 'annuler'" class="flex flex-col gap-3 rounded-2xl border-3 border-retard bg-white p-4" novalidate @submit.prevent="annulation.post(`${adresse}/annuler`, fermer)">
                    <p>La facture {{ facture.numero }} ne comptera plus. Elle restera visible, avec son numéro.<template v-if="facture.locataire_cents + facture.caf_cents > 0"> L'argent déjà reçu ({{ euros(facture.locataire_cents + facture.caf_cents) }}) deviendra un trop-perçu.</template></p>
                    <Input v-model="annulation.motif" label="Pourquoi ?" name="motif" maxlength="200" :error="annulation.errors.motif" />
                    <Button type="submit" variant="danger" :loading="annulation.processing">Annuler la facture</Button>
                    <Button variant="secondary" @click="action = null">Ne rien changer</Button>
                </form>
                <button v-else type="button" class="min-h-12 rounded-xl font-bold text-retard underline underline-offset-4" @click="action = 'annuler'">Annuler cette facture</button>
            </section>
        </div>
    </HotelLayout>
</template>
