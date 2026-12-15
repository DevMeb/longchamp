<script setup lang="ts">
// Écran provisoire d'un onglet pas encore construit (routes/hotel.php) : à supprimer à l'étape 3.
import HotelLayout from '@/layouts/HotelLayout.vue';

defineProps<{ titre: string }>();
</script>

<template>
    <HotelLayout :titre="titre">
        <h1 class="font-titre text-titre font-bold">{{ titre }}</h1>
        <p class="mt-6 rounded-2xl border-2 border-bordure bg-white p-5">Cet écran est en préparation.</p>
    </HotelLayout>
</template>
