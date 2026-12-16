<script setup lang="ts">
// Ouvrir un PDF (et l'imprimer depuis la visionneuse du téléphone), ou l'envoyer par l'application de son
// choix (WhatsApp, e-mail…). « Envoyer » n'apparaît que si le téléphone sait partager un fichier.
import { onMounted, ref } from 'vue';
import Button from '@/components/ui/Button.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';

const props = defineProps<{ adresse: string; fichier: string; titre: string }>();

const partage = ref(false);
const enCours = ref(false);
const erreur = ref(false);

onMounted(() => {
    const essai = new File([''], 'essai.pdf', { type: 'application/pdf' });
    partage.value = typeof navigator.canShare === 'function' && navigator.canShare({ files: [essai] });
});

async function envoyer(): Promise<void> {
    enCours.value = true;
    erreur.value = false;
    try {
        const reponse = await fetch(props.adresse, { credentials: 'same-origin' });
        if (!reponse.ok) {
            throw new Error(String(reponse.status));
        }
        const fichier = new File([await reponse.blob()], props.fichier, { type: 'application/pdf' });
        await navigator.share({ files: [fichier], title: props.titre });
    } catch (e) {
        // L'utilisateur a fermé la fenêtre de partage : ce n'est pas une erreur
        erreur.value = !(e instanceof DOMException && e.name === 'AbortError');
    } finally {
        enCours.value = false;
    }
}
</script>

<template>
    <div class="flex flex-col gap-2.5">
        <LienBouton :href="adresse" icone="facture" externe><slot>Voir le PDF</slot></LienBouton>
        <Button v-if="partage" variant="secondary" :loading="enCours" @click="envoyer">
            <template #icone><Icone nom="envoyer" /></template>
            Envoyer
        </Button>
        <p v-if="erreur" role="alert" class="font-bold text-retard">L'envoi n'a pas marché. Ouvrez le PDF, puis partagez-le.</p>
    </div>
</template>
