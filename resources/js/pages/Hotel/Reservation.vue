<script setup lang="ts">
// Demande du 30/12/2026 : tenir une chambre et envoyer les deux documents avant le paiement. Remplace la fiche
// du locataire tant qu'il n'est pas entré.
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { etatsDepot } from '@/components/hotel/etats';
import Button from '@/components/ui/Button.vue';
import Choix from '@/components/ui/Choix.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { LigneDepot } from '@/types/hotel';
import { euros } from '@/utils/argent';
import { reduirePhoto } from '@/utils/photo';

interface Reservation {
    sejour: number;
    nom: string;
    prenom: string;
    telephone: string | null;
    chambre: string | null;
    zone: string | null;
    arrivee: string;
    loyer: { facture: number; numero: string; cents: number; reste_cents: number } | null;
    depot: LigneDepot | null;
    contrat_valide: boolean;
    tuteur: string | null;
    identite: boolean;
    manque: string[];
    loyer_recu_cents: number;
}

const props = defineProps<{ reservation: Reservation }>();

const adresse = computed(() => `/hotel/locataires/${props.reservation.sejour}`);
const caution = useForm({});
const entree = useForm<{ identite: File | null }>({ identite: null });
const annulation = useForm({ comment: 'cash' as 'cash' | 'transfer' | null });
const annuler = ref(false);
const cautionRecue = computed(() => props.reservation.depot?.etat === 'solde');
const loyerPaye = computed(() => props.reservation.loyer !== null && props.reservation.loyer.reste_cents === 0);
const aRendre = computed(() => props.reservation.loyer_recu_cents + (cautionRecue.value ? (props.reservation.depot?.cents ?? 0) : 0));

async function choisirPhoto(evenement: Event): Promise<void> {
    const fichier = (evenement.target as HTMLInputElement).files?.[0] ?? null;
    entree.identite = fichier ? await reduirePhoto(fichier) : null;
}
</script>

<template>
    <HotelLayout :titre="`Réservation de ${reservation.nom}`">
        <LienRetour href="/hotel/locataires">Locataires</LienRetour>
        <h1 class="font-titre text-titre font-bold wrap-anywhere">{{ reservation.nom }}</h1>
        <p class="text-xl text-texte-secondaire">Chambre {{ reservation.chambre }} · {{ reservation.zone }}</p>
        <p v-if="reservation.telephone"><a :href="`tel:${reservation.telephone}`" class="inline-flex min-h-12 items-center rounded-xl text-xl font-bold underline underline-offset-4">{{ reservation.telephone }}</a></p>

        <div class="mt-4 flex flex-col gap-4">
            <p class="rounded-2xl bg-bordure px-4 py-3.5 text-2xl font-bold">Chambre réservée<span class="block text-xl font-normal">Arrivée le {{ reservation.arrivee }}</span></p>

            <section aria-labelledby="loyer" class="flex flex-col gap-3 rounded-2xl border-2 border-bordure bg-white p-4">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="loyer" class="flex flex-col text-xl font-bold">1er loyer<span v-if="reservation.loyer" class="text-petit font-normal text-texte-secondaire">Facture {{ reservation.loyer.numero }} · {{ euros(reservation.loyer.cents) }}</span></h2>
                    <span class="flex-none rounded-lg px-2.5 py-1.5 text-petit font-bold" :class="loyerPaye ? etatsDepot.solde.classes : etatsDepot.a_payer.classes">{{ loyerPaye ? 'Payé' : 'À payer' }}</span>
                </div>
                <template v-if="reservation.loyer">
                    <LienBouton :href="`/hotel/factures/${reservation.loyer.facture}/pdf/voir`" icone="envoyer">Voir et envoyer</LienBouton>
                    <LienBouton v-if="!loyerPaye" :href="`/hotel/encaisser?locataire=${reservation.sejour}`" icone="argent">Loyer reçu</LienBouton>
                </template>
            </section>

            <section v-if="reservation.depot" aria-labelledby="caution" class="flex flex-col gap-3 rounded-2xl border-2 border-bordure bg-white p-4">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="caution" class="flex flex-col text-xl font-bold">Caution<span class="text-petit font-normal text-texte-secondaire">Demande {{ reservation.depot.numero }} · {{ euros(reservation.depot.cents) }} en espèces</span></h2>
                    <span class="flex-none rounded-lg px-2.5 py-1.5 text-petit font-bold" :class="etatsDepot[reservation.depot.etat].classes">{{ etatsDepot[reservation.depot.etat].texte }}</span>
                </div>
                <LienBouton :href="`/hotel/depots-de-garantie/${reservation.depot.id}/pdf/voir`" icone="envoyer">Voir et envoyer</LienBouton>
                <Button v-if="!cautionRecue" variant="secondary" :loading="caution.processing" @click="caution.post(`${adresse}/reservation/caution`, { preserveScroll: true })"><template #icone><Icone nom="argent" /></template>Caution reçue</Button>
                <button v-else type="button" :disabled="caution.processing" class="min-h-12 self-start rounded-xl font-bold text-retard underline underline-offset-4" @click="caution.post(`${adresse}/reservation/caution/annuler`, { preserveScroll: true })">Je me suis trompé : pas encore reçue</button>
            </section>

            <LienBouton v-if="reservation.contrat_valide" :href="`${adresse}/contrat/projet/voir`" icone="envoyer">Contrat et règlement, à lire avant</LienBouton>
            <LienBouton :href="`${adresse}/tuteur`" icone="locataire">{{ reservation.tuteur ? `Son tuteur : ${reservation.tuteur}` : 'Ajouter un tuteur' }}</LienBouton>

            <form class="flex flex-col gap-3 rounded-2xl border-3 border-anthracite bg-white p-4" novalidate @submit.prevent="entree.post(`${adresse}/reservation/entrer`)">
                <h2 class="text-xl font-bold">{{ reservation.prenom }} est là ?</h2>
                <ul v-if="reservation.manque.length > 0" class="flex flex-col gap-1.5 rounded-xl bg-attention-fond p-3">
                    <li v-for="texte in reservation.manque" :key="texte">{{ texte }}</li>
                </ul>
                <template v-else>
                    <label v-if="!reservation.identite" class="flex flex-col gap-2">
                        <span class="font-bold">Photo de sa pièce d'identité (facultatif)</span>
                        <input type="file" name="identite" accept="image/jpeg,image/png" class="w-full rounded-xl border-2 border-champ bg-white p-3 text-petit file:mr-3 file:min-h-11 file:rounded-lg file:border-0 file:bg-anthracite file:px-4 file:font-bold file:text-white" @change="choisirPhoto">
                        <span v-if="entree.errors.identite" role="alert" class="font-bold text-retard">{{ entree.errors.identite }}</span>
                    </label>
                    <Button type="submit" size="lg" :loading="entree.processing"><template #icone><Icone nom="entrer" /></template>Faire entrer</Button>
                </template>
            </form>

            <LienBouton :href="`${adresse}/corriger`" icone="modifier">Corriger le nom ou la caution</LienBouton>
            <button v-if="!annuler" type="button" class="min-h-12 self-start rounded-xl text-left font-bold text-retard underline underline-offset-4" @click="annuler = true">Annuler la réservation</button>
            <form v-else class="flex flex-col gap-3 rounded-2xl border-3 border-retard bg-white p-4" novalidate @submit.prevent="annulation.post(`${adresse}/reservation/annuler`)">
                <p>La chambre {{ reservation.chambre }} redevient libre. La facture et la demande de caution sont annulées ; leurs numéros restent visibles.</p>
                <p v-if="aRendre > 0" class="rounded-xl bg-attention-fond p-3"><strong>Rendez {{ euros(aRendre) }} à {{ reservation.prenom }}</strong><template v-if="cautionRecue">, dont la caution en espèces</template>. L'appli le note.</p>
                <Choix v-if="reservation.loyer_recu_cents > 0" v-model="annulation.comment" :legende="`${euros(reservation.loyer_recu_cents)} de loyer rendus comment ?`" :colonnes="2" :options="[{ valeur: 'cash', titre: 'Espèces' }, { valeur: 'transfer', titre: 'Virement' }]" />
                <Button type="submit" variant="danger" :loading="annulation.processing">Oui, annuler la réservation</Button>
                <Button variant="secondary" @click="annuler = false">Ne rien changer</Button>
            </form>
        </div>
    </HotelLayout>
</template>
