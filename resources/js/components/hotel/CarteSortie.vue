<script setup lang="ts">
// État des lieux de sortie : pendant « Faire sortir », à la fin, et sur la fiche. Jamais obligatoire.
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import type { SortieEtatDesLieux } from '@/types/hotel';

const props = defineProps<{ sejour: number; sortie: SortieEtatDesLieux }>();

const textes = {
    a_faire: { phrase: 'Faites le tour de la chambre ensemble : clés, badges, dégâts.', bouton: 'Faire l\'état des lieux de sortie' },
    en_cours: { phrase: 'L\'état des lieux de sortie est commencé. Il reste à le finir.', bouton: 'Continuer l\'état des lieux de sortie' },
    papier: { phrase: 'L\'état des lieux de sortie est à signer sur papier, puis à prendre en photo.', bouton: 'Photographier le papier signé' },
};
const enCours = ref(false);

function ouvrir(): void {
    router.post(`/hotel/locataires/${props.sejour}/etat-des-lieux/sortie`, {}, {
        onStart: () => { enCours.value = true; },
        onFinish: () => { enCours.value = false; },
    });
}
</script>

<template>
    <div v-if="sortie.etape !== 'fait'" class="flex flex-col gap-3 rounded-2xl bg-attention-fond p-4 text-left">
        <p>{{ textes[sortie.etape].phrase }}</p>
        <p v-if="!sortie.avec_entree" class="text-petit"><strong>Pas d'état des lieux d'entrée</strong> : un dégât sera difficile à faire payer.</p>
        <Button :loading="enCours" @click="ouvrir">{{ textes[sortie.etape].bouton }}</Button>
    </div>
    <div v-else class="flex flex-col gap-3 rounded-2xl bg-ajour-fond p-4 text-left text-ajour">
        <p class="font-bold">État des lieux de sortie fait.<template v-if="sortie.a_facturer > 0"> {{ sortie.a_facturer }} {{ sortie.a_facturer > 1 ? 'choses manquent ou sont abîmées' : 'chose manque ou est abîmée' }}.</template></p>
        <LienBouton v-if="sortie.a_facturer > 0" :href="`/hotel/locataires/${sejour}/facture-divers`">Facturer une perte ou un dégât</LienBouton>
    </div>
</template>
