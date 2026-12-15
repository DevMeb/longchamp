<script setup lang="ts">
// Logo retenu le 15/12/2026 (~/DevMeb/docs/specs/hotel-charte/fer-a-cheval.svg)
withDefaults(defineProps<{ taille?: number }>(), { taille: 30 });
</script>

<template>
    <svg :width="taille" :height="taille" viewBox="0 0 100 100" aria-hidden="true" class="flex-none text-rouge">
        <path
            fill="currentColor"
            fill-rule="evenodd"
            d="M 30 9 C 8 25, 2 60, 20 82 C 33 97, 67 97, 80 82 C 98 60, 92 25, 70 9 L 62 14 C 78 30, 81 58, 67 72 C 58 80, 42 80, 33 72 C 19 58, 22 30, 38 14 Z M 18.26 30.54 L 21.49 23.77 L 24.74 25.32 L 21.51 32.09 Z M 14.60 50.75 L 15.01 43.26 L 18.60 43.46 L 18.20 50.95 Z M 20.85 73.18 L 17.55 66.44 L 20.78 64.86 L 24.08 71.59 Z M 82.45 66.44 L 79.15 73.18 L 75.92 71.59 L 79.22 64.86 Z M 84.99 43.26 L 85.40 50.75 L 81.80 50.95 L 81.40 43.46 Z M 78.51 23.77 L 81.74 30.54 L 78.49 32.09 L 75.26 25.32 Z"
        />
    </svg>
</template>
