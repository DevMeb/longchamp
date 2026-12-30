<script setup lang="ts">
// Volet « Ses documents » de la fiche : contrat, états des lieux, attestations, reçus espèces, pièce d'identité.
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import CarteEtatDesLieux from '@/components/hotel/CarteEtatDesLieux.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import Volet from '@/components/ui/Volet.vue';
import type { FicheLocataire } from '@/types/hotel';
import { euros } from '@/utils/argent';

const props = defineProps<{ locataire: FicheLocataire }>();

const recus = computed(() => props.locataire.paiements.filter((p) => p.recu !== null));
const etatsDesLieux = computed(() => props.locataire.etat_des_lieux.liste);
const contratSigne = computed(() => props.locataire.contrats.some((c) => !c.remplace));
const detail = computed(() => [
    contratSigne.value ? 'contrat' : '',
    etatsDesLieux.value.length > 0 ? 'état des lieux' : '',
    props.locataire.attestations.length > 0 ? 'attestation' : '',
    recus.value.length > 0 ? `${recus.value.length} ${recus.value.length > 1 ? 'reçus espèces' : 'reçu espèces'}` : '',
].filter(Boolean).join(' · ') || null);

function remarque(ligne: FicheLocataire['etat_des_lieux']['liste'][number]): string | null {
    if (ligne.remplace) return 'Remplacé';
    if (ligne.mode === 'refused') return 'Pas signé';

    return ligne.mode === 'paper' && ligne.pages.length === 0 ? 'À signer' : null;
}
</script>

<template>
    <Volet titre="Ses documents" :detail="detail" icone="facture" groupe="fiche">
        <Link v-for="contrat in locataire.contrats" :key="`c${contrat.id}`" :href="contrat.a_photographier ? `/hotel/locataires/${locataire.id}/contrat` : `/hotel/contrats/${contrat.id}/pdf/voir`" class="flex min-h-15 items-center justify-between gap-3 rounded-xl border-2 border-bordure px-3 py-2">
            <span class="flex flex-col"><strong>Contrat {{ contrat.numero }}</strong><span class="text-petit text-texte-secondaire">{{ contrat.date }}</span></span>
            <strong v-if="contrat.a_photographier || contrat.remplace" class="text-petit text-retard">{{ contrat.remplace ? 'Remplacé' : 'À signer' }}</strong>
        </Link>
        <LienBouton v-if="!locataire.parti" :href="`/hotel/locataires/${locataire.id}/contrat`">{{ !locataire.contrat_valide ? 'Voir le projet de contrat' : contratSigne ? 'Son contrat' : 'Lire et signer le contrat' }}</LienBouton>
        <Link v-for="ligne in etatsDesLieux" :key="`e${ligne.id}`" :href="`/hotel/etats-des-lieux/${ligne.id}`" class="flex min-h-15 items-center justify-between gap-3 rounded-xl border-2 border-bordure px-3 py-2">
            <span class="flex flex-col"><strong>État des lieux {{ ligne.sortie ? 'de sortie' : 'd\'entrée' }}</strong><span class="text-petit text-texte-secondaire">{{ ligne.date }}</span></span>
            <strong v-if="remarque(ligne)" class="text-petit text-retard">{{ remarque(ligne) }}</strong>
        </Link>
        <!-- « Déjà là », changement de chambre : possible, sans rappel en haut de la fiche -->
        <CarteEtatDesLieux v-if="!locataire.etat_des_lieux.rappeler" :sejour="locataire.id" :etape="locataire.etat_des_lieux.etape" />
        <Link v-for="attestation in locataire.attestations" :key="`a${attestation.id}`" :href="`/hotel/locataires/${locataire.id}/attestations/${attestation.id}/voir`" class="flex min-h-15 items-center rounded-xl border-2 border-bordure px-3 py-2">
            <span class="flex flex-col"><strong>Attestation de résidence</strong><span class="text-petit text-texte-secondaire">Faite le {{ attestation.date }}</span></span>
        </Link>
        <LienBouton v-if="!locataire.parti" :href="`/hotel/locataires/${locataire.id}/attestation`">{{ locataire.attestations.length > 0 ? 'Nouvelle attestation de résidence' : 'Faire une attestation de résidence' }}</LienBouton>
        <Link v-for="paiement in recus" :key="paiement.id" :href="`/hotel/paiements/${paiement.id}/recu/voir`" class="flex min-h-15 items-center justify-between gap-3 rounded-xl border-2 border-bordure px-3 py-2">
            <span class="flex flex-col"><strong>Reçu {{ paiement.recu }}</strong><span class="text-petit text-texte-secondaire">{{ euros(paiement.cents) }} · {{ paiement.date }}</span></span>
            <strong v-if="paiement.annule" class="text-petit text-retard">Annulé</strong>
        </Link>
        <Link v-if="locataire.identite" :href="`/hotel/locataires/${locataire.id}/identite/voir`" class="flex min-h-15 items-center rounded-xl border-2 border-bordure px-3 py-2 font-bold">Pièce d'identité</Link>
        <p v-if="recus.length === 0 && etatsDesLieux.length === 0 && locataire.attestations.length === 0 && locataire.contrats.length === 0 && !locataire.identite">Aucun document pour l'instant.</p>
    </Volet>
</template>
