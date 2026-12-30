<script setup lang="ts">
// Petit nombre qui se règle avec − et +. Le nom est au singulier : « Clé », « Badge ».
withDefaults(defineProps<{ label: string; min?: number; max?: number }>(), { min: 0, max: 10 });
const nombre = defineModel<number>({ required: true });
const bouton = 'flex size-14 flex-none items-center justify-center rounded-xl border-2 border-texte bg-white text-3xl leading-none font-bold transition-colors duration-150 hover:bg-fond disabled:border-bordure disabled:text-texte-secondaire';
</script>

<template>
    <div class="flex items-center justify-between gap-3" role="group" :aria-label="label">
        <span class="min-w-0 text-xl font-bold">{{ label }}</span>
        <span class="flex flex-none items-center gap-2">
            <button type="button" :class="bouton" :disabled="nombre <= min" :aria-label="`${label} : un de moins`" @click="nombre--"><span aria-hidden="true">−</span></button>
            <output class="w-10 text-center text-2xl font-bold tabular-nums">{{ nombre }}</output>
            <button type="button" :class="bouton" :disabled="nombre >= max" :aria-label="`${label} : un de plus`" @click="nombre++"><span aria-hidden="true">+</span></button>
        </span>
    </div>
</template>
