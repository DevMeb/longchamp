<script setup lang="ts">
// Saisie d'un montant en euros : gros chiffres et clavier numérique. Le serveur lit et vérifie le texte.
import { useId } from 'vue';

defineOptions({ inheritAttrs: false });
defineProps<{ label: string; error?: string | null }>();

const montant = defineModel<string>({ required: true });
const errorId = useId();
</script>

<template>
    <label class="flex flex-col gap-2">
        <span class="text-xl font-bold">{{ label }}</span>
        <span
            class="flex min-h-18 items-center rounded-xl border-2 bg-white px-4 text-3xl font-bold focus-within:outline-3 focus-within:outline-offset-3 focus-within:outline-caf"
            :class="error ? 'border-retard' : 'border-champ'"
        >
            <input
                v-bind="$attrs"
                v-model="montant"
                type="text"
                inputmode="decimal"
                autocomplete="off"
                class="w-full min-w-0 flex-1 bg-transparent outline-none focus-visible:outline-none"
                :aria-invalid="!!error"
                :aria-describedby="error ? errorId : undefined"
            >
            <span>€</span>
        </span>
        <span v-if="error" :id="errorId" role="alert" class="font-bold text-retard">{{ error }}</span>
    </label>
</template>
