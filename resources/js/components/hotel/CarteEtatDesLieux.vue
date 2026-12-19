<script setup lang="ts">
// Rappel de l'état des lieux à faire, sur la fiche et à la fin de « Faire entrer ».
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Button from '@/components/ui/Button.vue';
import type { EtatDesLieuxLocataire } from '@/types/hotel';

const props = defineProps<{ sejour: number; etape: EtatDesLieuxLocataire['etape'] }>();

const textes = {
    a_faire: { phrase: 'Faites le tour de la chambre ensemble, avant de donner les clés.', bouton: 'Faire l\'état des lieux' },
    en_cours: { phrase: 'L\'état des lieux est commencé. Il reste à le finir et à le faire signer.', bouton: 'Continuer l\'état des lieux' },
    papier: { phrase: 'L\'état des lieux est à signer sur papier, puis à prendre en photo.', bouton: 'Photographier le papier signé' },
};
const enCours = ref(false);

/** Commence l'état des lieux, ou rouvre celui qui existe. */
function ouvrir(): void {
    router.post(`/hotel/locataires/${props.sejour}/etat-des-lieux`, {}, {
        onStart: () => { enCours.value = true; },
        onFinish: () => { enCours.value = false; },
    });
}
</script>

<template>
    <div v-if="etape !== null && etape !== 'fait'" class="flex flex-col gap-3 rounded-2xl bg-attention-fond p-4 text-left">
        <p>{{ textes[etape].phrase }}</p>
        <Button :loading="enCours" @click="ouvrir">{{ textes[etape].bouton }}</Button>
    </div>
</template>
