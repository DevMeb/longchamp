<script setup lang="ts">
// Maquettes : V1Locataire, V1LocataireDocs. Contrat, attestation et état des lieux arrivent au lot 2.
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import ChoixCaution, { type ReponseCaution } from '@/components/hotel/ChoixCaution.vue';
import LienFacture from '@/components/hotel/LienFacture.vue';
import Button from '@/components/ui/Button.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import LienRetour from '@/components/ui/LienRetour.vue';
import LigneValeur from '@/components/ui/LigneValeur.vue';
import Volet from '@/components/ui/Volet.vue';
import HotelLayout from '@/layouts/HotelLayout.vue';
import type { FicheLocataire } from '@/types/hotel';
import { euros } from '@/utils/argent';

const props = defineProps<{ locataire: FicheLocataire }>();

const caf = { none: null, paid_to_tenant: null, pending: 'dossier CAF en cours', paid_to_hotel: "CAF versée à l'hôtel" };
const ouvertes = computed(() => props.locataire.factures.filter((f) => f.reste_cents > 0).length);
const recus = computed(() => props.locataire.paiements.filter((p) => p.recu !== null));
const enCours = ref(false);
const aSupprimer = ref<number | null>(null);

function envoyer(adresse: string, donnees: Record<string, string | number> = {}): void {
    router.post(adresse, donnees, {
        preserveScroll: true,
        onStart: () => { enCours.value = true; },
        onFinish: () => { enCours.value = false; aSupprimer.value = null; },
    });
}
const formCaution = useForm<ReponseCaution>({ caution: null, gardee: '', motif: '', comment: 'cash' });
const texteCaution = computed(() => {
    const c = props.locataire.caution;
    if (c === null) return 'Aucune';
    if (c.choix === null) return euros(c.cents);

    return [c.gardee_cents ? `${euros(c.gardee_cents)} gardés` : '', c.rendue_cents ? `${euros(c.rendue_cents)} rendus` : ''].filter(Boolean).join(', ');
});
const rendre = ref(false);
const rouvrir = ref(false);
function tropPercu(choix: 'keep' | 'refunded', comment: 'cash' | 'transfer' = 'cash'): void {
    rendre.value = false;
    envoyer(`/hotel/locataires/${props.locataire.id}/trop-percu`, { choix, comment, cents: props.locataire.trop_percu_cents });
}
</script>

<template>
    <HotelLayout :titre="locataire.nom">
        <LienRetour href="/hotel/locataires">Locataires</LienRetour>
        <h1 class="font-titre text-titre font-bold">{{ locataire.nom_complet }}</h1>
        <p class="text-xl text-texte-secondaire">
            <template v-if="locataire.parti">{{ locataire.detail }}</template>
            <template v-else>Chambre {{ locataire.chambre }} · {{ locataire.zone }}<template v-if="caf[locataire.caf]"> · {{ caf[locataire.caf] }}</template></template>
        </p>
        <p v-if="locataire.telephone"><a :href="`tel:${locataire.telephone.replace(/[^+\d]/g, '')}`" class="inline-flex min-h-12 items-center rounded-sm font-bold underline underline-offset-4">{{ locataire.telephone }}</a></p>

        <div class="mt-4 flex flex-col gap-4">
            <div v-if="locataire.solde_cents > 0" class="rounded-2xl px-4 py-3.5" :class="locataire.retard_cents + locataire.caf_retard_cents > 0 ? 'bg-retard text-white' : 'bg-attention-fond'">
                <p class="text-2xl font-bold">Reste à payer : {{ euros(locataire.solde_cents) }}</p>
                <p v-if="locataire.retard_cents > 0 && locataire.retard_cents < locataire.solde_cents">dont {{ euros(locataire.retard_cents) }} en retard</p>
                <p v-if="locataire.caf_retard_cents > 0">dont {{ euros(locataire.caf_retard_cents) }} que la CAF n'a pas versés à temps</p>
                <p v-if="locataire.caf_cents > 0">dont {{ euros(locataire.caf_cents) }} attendus de la CAF</p>
            </div>
            <p v-else class="rounded-2xl bg-ajour-fond px-4 py-3.5 text-2xl font-bold text-ajour">{{ locataire.parti ? 'Rien à payer' : 'À jour' }}</p>

            <div class="grid gap-3 sm:grid-cols-2">
                <LienBouton :href="`/hotel/encaisser?locataire=${locataire.id}`" variante="principal" icone="argent">Encaisser</LienBouton>
                <LienBouton v-if="locataire.caf === 'paid_to_hotel' || locataire.caf === 'pending'" :href="`/hotel/caf?locataire=${locataire.id}`" variante="caf" icone="caf">La CAF a payé</LienBouton>
            </div>

            <div v-if="locataire.depart_prevu" class="flex flex-col gap-2.5 rounded-2xl bg-attention-fond p-4">
                <p class="text-xl">Départ prévu le <strong>{{ locataire.depart_prevu }}</strong></p>
                <div class="grid gap-2.5 sm:grid-cols-2">
                    <LienBouton :href="`/hotel/locataires/${locataire.id}/sortir`" icone="sortir">Faire sortir</LienBouton>
                    <Button variant="secondary" :disabled="enCours" @click="envoyer(`/hotel/locataires/${locataire.id}/depart/annuler`)">Finalement, {{ locataire.prenom }} reste</Button>
                </div>
            </div>

            <form v-if="locataire.parti && locataire.caution && locataire.caution.choix === null" class="flex flex-col gap-5 rounded-2xl border-3 border-anthracite bg-white p-4" novalidate @submit.prevent="formCaution.post(`/hotel/locataires/${locataire.id}/caution`, { preserveScroll: true })">
                <ChoixCaution :reponse="formCaution" :cents="locataire.caution.cents" :doit="locataire.a_payer_cents + locataire.caf_retard_cents" :caf="locataire.caf_retard_cents" :erreurs="formCaution.errors" />
                <Button type="submit" :loading="formCaution.processing">Régler la caution</Button>
            </form>

            <div v-if="locataire.a_decider_cents > 0" class="flex flex-col gap-3 rounded-2xl border-2 border-texte bg-attention-fond p-4">
                <p><strong>Trop-perçu : {{ euros(locataire.trop_percu_cents) }}</strong>. Que faire de cet argent ?</p>
                <div class="grid gap-2.5 sm:grid-cols-2">
                    <Button v-if="!locataire.parti" variant="secondary" :disabled="enCours" @click="tropPercu('keep')">Déduire des prochains loyers</Button>
                    <Button variant="secondary" :disabled="enCours" @click="rendre = true">Rendu à {{ locataire.prenom }}</Button>
                </div>
            </div>
            <div v-else-if="locataire.trop_percu_cents > 0" class="flex flex-col gap-2 rounded-2xl bg-ajour-fond p-4 text-ajour">
                <p><strong>{{ euros(locataire.trop_percu_cents) }} d'avance</strong>, à déduire de ses prochaines factures.</p>
                <button type="button" :disabled="enCours" class="min-h-12 self-start rounded-xl font-bold underline underline-offset-4" @click="rendre = true">Finalement, rendu à {{ locataire.prenom }}</button>
            </div>

            <div v-if="rendre && locataire.trop_percu_cents > 0" class="flex flex-col gap-2.5 rounded-2xl border-3 border-anthracite bg-white p-4">
                <p class="text-xl font-bold">{{ euros(locataire.trop_percu_cents) }} rendus comment ?</p>
                <div class="grid grid-cols-2 gap-2.5">
                    <Button :disabled="enCours" @click="tropPercu('refunded', 'cash')">En espèces</Button>
                    <Button :disabled="enCours" @click="tropPercu('refunded', 'transfer')">Par virement</Button>
                </div>
                <Button variant="secondary" @click="rendre = false">Ne rien changer</Button>
            </div>

            <section aria-label="Détails" class="flex flex-col gap-2.5">
                <Volet v-if="locataire.ce_mois" titre="Ce mois-ci" :detail="locataire.ce_mois.periode" icone="calendrier" groupe="fiche">
                    <LigneValeur nom="Loyer">{{ euros(locataire.ce_mois.loyer_cents) }}</LigneValeur>
                    <LigneValeur :nom="`Payé par ${locataire.prenom}`">− {{ euros(locataire.ce_mois.locataire_cents) }}</LigneValeur>
                    <LigneValeur nom="Payé par la CAF">− {{ euros(locataire.ce_mois.caf_cents) }}</LigneValeur>
                    <LigneValeur nom="Reste">{{ euros(locataire.ce_mois.reste_cents) }}</LigneValeur>
                </Volet>

                <Volet v-if="locataire.loyer.cents !== null" titre="Son loyer" :detail="`${euros(locataire.loyer.cents)} · paie le ${locataire.loyer.jour}`" icone="argent" groupe="fiche">
                    <LigneValeur nom="Loyer">{{ euros(locataire.loyer.cents) }}</LigneValeur>
                    <LigneValeur v-if="locataire.loyer.prevu" :nom="`À partir du ${locataire.loyer.prevu.des}`">{{ euros(locataire.loyer.prevu.cents) }}</LigneValeur>
                    <template v-if="locataire.loyer.caf_habituel_cents !== null">
                        <LigneValeur nom="La CAF verse d'habitude">{{ euros(locataire.loyer.caf_habituel_cents) }}</LigneValeur>
                        <LigneValeur v-if="locataire.loyer.part_habituelle_cents !== null" :nom="`${locataire.prenom} paie d'habitude`">{{ euros(locataire.loyer.part_habituelle_cents) }}</LigneValeur>
                    </template>
                    <LigneValeur nom="Caution">{{ texteCaution }}</LigneValeur>
                    <p v-if="locataire.caution?.motif" class="text-petit text-texte-secondaire">Part gardée : {{ locataire.caution.motif }}</p>
                    <button v-if="locataire.caution?.choix" type="button" :disabled="enCours" class="min-h-12 self-start rounded-xl font-bold text-retard underline underline-offset-4" @click="envoyer(`/hotel/locataires/${locataire.id}/caution/annuler`)">Caution réglée par erreur : l'annuler</button>
                    <p class="text-petit text-texte-secondaire">Paie le {{ locataire.loyer.jour }} de chaque mois · {{ locataire.loyer.personnes }} {{ (locataire.loyer.personnes ?? 1) > 1 ? 'personnes' : 'personne' }} · dans l'hôtel depuis le {{ locataire.loyer.arrivee }}.<template v-if="locataire.loyer.caf_habituel_cents !== null"> « D'habitude » = dernier versement de la CAF.</template></p>
                </Volet>

                <Volet titre="Ses paiements" :detail="`${locataire.paiements.length} ${locataire.paiements.length > 1 ? 'paiements' : 'paiement'}`" icone="argent" groupe="fiche">
                    <p v-if="locataire.paiements.length === 0">Aucun paiement pour l'instant.</p>
                    <div v-for="paiement in locataire.paiements" :key="paiement.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-bordure pb-2.5 last:border-0 last:pb-0">
                        <span class="flex flex-col" :class="paiement.annule ? 'text-texte-secondaire line-through' : ''">
                            <strong class="text-xl">{{ euros(paiement.cents) }}</strong>
                            <span class="text-petit">{{ [paiement.comment, paiement.date, paiement.qui === 'Locataire' ? locataire.prenom : paiement.qui].filter(Boolean).join(' · ') }}</span>
                        </span>
                        <strong v-if="paiement.annule" class="text-petit">Annulé</strong>
                        <button v-else-if="aSupprimer !== paiement.id && !paiement.caution" type="button" class="min-h-12 rounded-xl px-2 font-bold text-retard underline underline-offset-4" @click="aSupprimer = paiement.id">Supprimer</button>
                        <div v-else-if="aSupprimer === paiement.id" class="flex w-full flex-col gap-2.5">
                            <p>Ce paiement ne comptera plus. Il restera visible, marqué « annulé ».</p>
                            <Button variant="danger" :loading="enCours" @click="envoyer(`/hotel/paiements/${paiement.id}/annuler`)">Supprimer {{ euros(paiement.cents) }}</Button>
                            <Button variant="secondary" @click="aSupprimer = null">Ne rien changer</Button>
                        </div>
                    </div>
                    <div v-for="remboursement in locataire.remboursements" :key="`r${remboursement.id}`" class="flex flex-wrap items-center justify-between gap-2 border-t border-bordure pt-2.5">
                        <span class="flex flex-col"><strong class="text-xl">Rendu : {{ euros(remboursement.cents) }}</strong><span class="text-petit">{{ remboursement.date }}</span></span>
                        <button type="button" :disabled="enCours" class="min-h-12 rounded-xl px-2 font-bold text-retard underline underline-offset-4" @click="envoyer(`/hotel/remboursements/${remboursement.id}/annuler`)">Je me suis trompé</button>
                    </div>
                </Volet>

                <Volet titre="Ses factures" :detail="`${locataire.factures.length} ${locataire.factures.length > 1 ? 'factures' : 'facture'}${ouvertes > 0 ? ` · ${ouvertes} pas ${ouvertes > 1 ? 'payées' : 'payée'}` : ''}`" icone="facture" groupe="fiche">
                    <p v-if="locataire.factures.length === 0">Sa première facture se créera toute seule.</p>
                    <LienFacture v-for="facture in locataire.factures" :key="facture.id" :facture="facture" par-periode />
                </Volet>

                <Volet titre="Ses documents" :detail="recus.length > 0 ? `${recus.length} ${recus.length > 1 ? 'reçus espèces' : 'reçu espèces'}` : null" icone="facture" groupe="fiche">
                    <a v-for="paiement in recus" :key="paiement.id" :href="`/hotel/paiements/${paiement.id}/recu`" target="_blank" rel="noopener" class="flex min-h-15 items-center justify-between gap-3 rounded-xl border-2 border-bordure px-3 py-2">
                        <span class="flex flex-col"><strong>Reçu {{ paiement.recu }}</strong><span class="text-petit text-texte-secondaire">{{ euros(paiement.cents) }} · {{ paiement.date }}</span></span>
                        <strong v-if="paiement.annule" class="text-petit text-retard">Annulé</strong>
                    </a>
                    <a v-if="locataire.identite" :href="`/hotel/locataires/${locataire.id}/identite`" target="_blank" rel="noopener" class="flex min-h-15 items-center rounded-xl border-2 border-bordure px-3 py-2 font-bold">Pièce d'identité</a>
                    <p v-if="recus.length === 0 && !locataire.identite">Aucun document pour l'instant.</p>
                </Volet>

                <Volet v-if="locataire.tuteur" titre="Son tuteur" :detail="locataire.tuteur.nom" icone="locataire" groupe="fiche">
                    <p v-if="locataire.tuteur.telephone">{{ locataire.tuteur.telephone }}</p>
                    <p class="font-bold">Les factures sont envoyées à :</p>
                    <p v-if="locataire.tuteur.adresses.length === 0">Aucune adresse pour l'instant.</p>
                    <p v-for="a in locataire.tuteur.adresses" :key="a.email ?? a.nom" class="wrap-anywhere">{{ a.nom === a.email ? a.email : `${a.nom} · ${a.email}` }}</p>
                    <LienBouton :href="`/hotel/locataires/${locataire.id}/tuteur`">Modifier son tuteur</LienBouton>
                </Volet>

                <Volet v-if="!locataire.parti" titre="Modifier" detail="Loyer, chambre, CAF, tuteur, erreur, sortie" icone="modifier" groupe="fiche">
                    <LienBouton :href="`/hotel/locataires/${locataire.id}/loyer`">Changer son loyer</LienBouton>
                    <LienBouton :href="`/hotel/locataires/${locataire.id}/chambre`">Changer de chambre</LienBouton>
                    <LienBouton :href="`/hotel/locataires/${locataire.id}/caf`">Sa situation CAF</LienBouton>
                    <LienBouton :href="`/hotel/locataires/${locataire.id}/tuteur`">Son tuteur</LienBouton>
                    <LienBouton :href="`/hotel/locataires/${locataire.id}/corriger`">Corriger une erreur</LienBouton>
                    <LienBouton :href="`/hotel/locataires/${locataire.id}/sortir`" icone="sortir" class="border-retard text-retard">Faire sortir</LienBouton>
                </Volet>

                <template v-if="locataire.sortie_annulable">
                    <button v-if="!rouvrir" type="button" class="min-h-12 self-start rounded-xl font-bold text-retard underline underline-offset-4" @click="rouvrir = true">Sortie faite par erreur : l'annuler</button>
                    <div v-else class="flex flex-col gap-2.5 rounded-2xl border-3 border-anthracite bg-white p-4">
                        <p>{{ locataire.prenom }} revient dans sa chambre. Sa caution et ses loyers redeviennent comme avant.</p>
                        <Button variant="danger" :loading="enCours" @click="envoyer(`/hotel/locataires/${locataire.id}/sortie/annuler`)">Oui, annuler la sortie</Button>
                        <Button variant="secondary" @click="rouvrir = false">Ne rien changer</Button>
                    </div>
                </template>
            </section>
        </div>
    </HotelLayout>
</template>
