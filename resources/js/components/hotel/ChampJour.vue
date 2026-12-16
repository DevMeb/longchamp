<script setup lang="ts">
// Jour de paiement, de 1 à 31 : une liste, en roulette sur téléphone (seul le jour du mois compte)
defineProps<{ label: string; error?: string | null }>();
const jour = defineModel<string>({ required: true });
</script>

<template>
    <label class="flex flex-col gap-2">
        <span class="text-xl font-bold">{{ label }}</span>
        <select v-model="jour" name="jour" :aria-invalid="!!error" class="min-h-15 w-full rounded-xl border-2 bg-white px-4 text-xl" :class="error ? 'border-retard' : 'border-champ'">
            <option value="" disabled>Choisir le jour du mois</option>
            <option v-for="n in 31" :key="n" :value="String(n)">le {{ n === 1 ? '1er' : n }} de chaque mois</option>
        </select>
        <span v-if="error" role="alert" class="font-bold text-retard">{{ error }}</span>
    </label>
</template>
