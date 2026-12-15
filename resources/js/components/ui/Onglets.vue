<script setup lang="ts" generic="T extends string">
defineProps<{ nom: string; onglets: { valeur: T; texte: string; nombre: number }[] }>();
const actif = defineModel<T>({ required: true });
</script>

<template>
    <div role="group" :aria-label="nom" class="grid auto-cols-fr grid-flow-col gap-2.5">
        <button
            v-for="onglet in onglets"
            :key="onglet.valeur"
            type="button"
            :aria-pressed="actif === onglet.valeur"
            class="flex min-h-15 items-center justify-center rounded-2xl border-3 px-2 text-center text-courant font-bold transition-colors duration-150"
            :class="actif === onglet.valeur ? 'border-texte bg-texte text-white' : 'border-champ bg-white hover:bg-fond'"
            @click="actif = onglet.valeur"
        >
            {{ onglet.texte }} ({{ onglet.nombre }})
        </button>
    </div>
</template>
