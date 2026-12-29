<script setup lang="ts">
// Voir un PDF dans l'application, ou l'envoyer. « Envoyer » n'apparaît que si le téléphone sait partager un fichier.
import Button from '@/components/ui/Button.vue';
import Icone from '@/components/ui/Icone.vue';
import LienBouton from '@/components/ui/LienBouton.vue';
import { usePartage } from '@/composables/usePartage';

defineProps<{ adresse: string; fichier: string; titre: string }>();

const { partage, enCours, erreur, envoyer } = usePartage();
</script>

<template>
    <div class="flex flex-col gap-2.5">
        <LienBouton :href="`${adresse}/voir`" icone="facture"><slot>Voir le PDF</slot></LienBouton>
        <Button v-if="partage" variant="secondary" :loading="enCours" @click="envoyer(adresse, fichier, titre)">
            <template #icone><Icone nom="envoyer" /></template>
            Envoyer
        </Button>
        <p v-if="erreur" role="alert" class="font-bold text-retard">L'envoi n'a pas marché. Réessayez.</p>
    </div>
</template>
