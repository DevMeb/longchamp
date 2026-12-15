<script setup lang="ts">
// Maquette : V1Accueil. Étape 1 : le cadre seulement ; les chambres arrivent à l'étape 2,
// Encaisser et Faire entrer à l'étape 3.
import { Link } from '@inertiajs/vue3';
import HotelLayout from '@/layouts/HotelLayout.vue';

defineProps<{ aujourdhui: string }>();
</script>

<template>
    <HotelLayout titre="Accueil">
        <h1 class="font-titre text-titre font-bold">Bonjour</h1>
        <p class="text-xl text-texte-secondaire">{{ aujourdhui }}</p>

        <p class="mt-6 rounded-2xl border-2 border-bordure bg-white p-5">L'application est en préparation. Vos chambres s'afficheront ici.</p>

        <Link href="/logout" method="post" as="button" class="mt-8 min-h-12 rounded-xl font-bold underline underline-offset-4">Se déconnecter</Link>
    </HotelLayout>
</template>
