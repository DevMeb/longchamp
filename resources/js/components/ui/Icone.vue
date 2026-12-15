<script setup lang="ts">
// Icônes des maquettes (trait de 2,4, grille de 24). Toujours décoratives : un mot les accompagne.
import { traces, type NomIcone } from '@/components/ui/icones';

withDefaults(defineProps<{ nom: NomIcone; taille?: number }>(), { taille: 28 });
</script>

<template>
    <svg
        :width="taille"
        :height="taille"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2.4"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        class="flex-none"
    >
        <path :d="traces[nom]" />
    </svg>
</template>
