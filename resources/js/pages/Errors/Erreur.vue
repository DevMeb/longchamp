<script setup lang="ts">
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import FerACheval from '@/components/layout/FerACheval.vue';

const props = defineProps<{ code: number }>();

const texte = computed(() => {
    switch (props.code) {
        case 403:
            return { titre: 'Accès refusé', aide: 'Votre compte ne permet pas d’ouvrir cet écran. Demandez à Mehdi.' };
        case 404:
            return { titre: 'Page introuvable', aide: 'Cette page n’existe pas ou plus.' };
        default:
            return { titre: 'Ça n’a pas marché', aide: 'L’application a un problème. Réessayez dans quelques minutes, puis appelez Mehdi.' };
    }
});
</script>

<template>
    <Head :title="texte.titre" />
    <main class="mx-auto flex min-h-dvh max-w-md flex-col items-center justify-center gap-5 px-6 text-center">
        <FerACheval :taille="72" />
        <h1 class="font-titre text-titre font-bold">{{ texte.titre }}</h1>
        <p class="text-xl text-texte-secondaire">{{ texte.aide }}</p>
        <!-- Lien ordinaire : repart d'une page neuve après une erreur -->
        <a href="/" class="flex min-h-16 w-full items-center justify-center rounded-2xl bg-anthracite px-5 text-xl font-bold text-white transition-colors duration-200 hover:bg-anthracite-fonce">Retour à l'accueil</a>
        <p class="text-petit text-texte-secondaire">Code {{ code }}</p>
    </main>
</template>
