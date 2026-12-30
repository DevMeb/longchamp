<script setup lang="ts">
// Le partage du téléphone n'accepte aucun destinataire : les adresses du tuteur sont copiées, puis le partage
// s'ouvre avec le PDF. Il reste à les coller dans « À ».
import { computed, ref } from 'vue';
import Button from '@/components/ui/Button.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import { usePartage, type SourcePdf } from '@/composables/usePartage';
import type { TuteurFacture } from '@/types/hotel';

const props = defineProps<{ tuteur: TuteurFacture; pdf: SourcePdf; fichier: string }>();

const { partage, enCours, erreur, pret, envoyer } = usePartage();
const copie = ref<'faite' | 'ratee' | null>(null);
const adresses = computed(() => props.tuteur.adresses.join(', '));

async function copier(): Promise<boolean> {
    try {
        await navigator.clipboard.writeText(adresses.value);
        copie.value = 'faite';
    } catch {
        copie.value = 'ratee';
    }

    return copie.value === 'faite';
}

/** Sans les adresses, le partage ne s'ouvre pas : le patron les chercherait dans le mail. */
async function envoyerAuTuteur(): Promise<void> {
    if (await copier()) {
        await envoyer(props.pdf, `${props.fichier}.pdf`, props.fichier);
    }
}
</script>

<template>
    <section class="flex flex-col gap-3 rounded-2xl border-2 border-bordure bg-white p-4" aria-label="Envoyer au tuteur">
        <p class="flex flex-col"><span class="text-petit text-texte-secondaire">À envoyer à</span><strong class="text-xl wrap-anywhere">{{ tuteur.nom }}</strong></p>
        <template v-if="tuteur.adresses.length > 0">
            <ul class="flex flex-col gap-1"><li v-for="a in tuteur.adresses" :key="a" class="wrap-anywhere">{{ a }}</li></ul>
            <Button v-if="partage" :loading="enCours" @click="envoyerAuTuteur">
                <template #icone><Icone nom="envoyer" /></template>
                Envoyer au tuteur
            </Button>
            <p v-if="partage" class="text-petit text-texte-secondaire">Les adresses sont copiées pour vous. Dans le mail, appuyez longtemps sur «&nbsp;À&nbsp;», puis «&nbsp;Coller&nbsp;».</p>
            <button type="button" class="min-h-12 self-start rounded-xl font-bold underline underline-offset-4" @click="copier">{{ tuteur.adresses.length > 1 ? 'Copier les adresses' : "Copier l'adresse" }}</button>
            <p v-if="copie === 'faite'" role="status" class="font-bold text-ajour">{{ tuteur.adresses.length > 1 ? 'Adresses copiées.' : 'Adresse copiée.' }}</p>
            <p v-if="copie === 'ratee'" role="alert" class="font-bold text-retard">Le téléphone n'a pas voulu copier. Appuyez longtemps sur l'adresse, au-dessus, pour la copier.</p>
            <p v-if="pret" role="status" class="font-bold">Le PDF est prêt : appuyez encore une fois sur «&nbsp;Envoyer au tuteur&nbsp;».</p>
            <p v-if="erreur" role="alert" class="font-bold text-retard">L'envoi n'a pas marché. Réessayez.</p>
        </template>
        <template v-else>
            <p>Aucune adresse e-mail pour l'instant.</p>
            <LienBouton :href="`/hotel/locataires/${tuteur.sejour}/tuteur`">Ajouter une adresse</LienBouton>
        </template>
    </section>
</template>
